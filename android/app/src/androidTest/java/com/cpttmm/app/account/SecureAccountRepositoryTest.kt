package com.cpttmm.app.account

import androidx.room.Room
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.cpttmm.app.crypto.TokenCipher
import com.cpttmm.app.data.local.AppDatabase
import com.cpttmm.app.navigation.AppDomain
import com.cpttmm.app.network.MobileApi
import com.cpttmm.app.network.MobileReleaseInfo
import com.cpttmm.app.network.RegistrationStatus
import com.cpttmm.app.preferences.GlobalPreferencesRepository
import com.cpttmm.app.registration.RegistrationDeviceIdProvider
import com.cpttmm.app.session.MobileSessionData
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import kotlinx.coroutines.withContext
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith
import java.time.Instant

@RunWith(AndroidJUnit4::class)
class SecureAccountRepositoryTest {
    private lateinit var database: AppDatabase
    private lateinit var repository: SecureAccountRepository

    @Before
    fun setUp() {
        database = Room.inMemoryDatabaseBuilder(
            ApplicationProvider.getApplicationContext(),
            AppDatabase::class.java,
        ).build()
        repository = SecureAccountRepository(database, TestCipher(), nowMillis = { 123L })
    }

    @After
    fun tearDown() {
        database.close()
    }

    @Test
    fun storesOnlyEncryptedTokensAndEnforcesFiveAccountLimit() = runBlocking {
        withContext(Dispatchers.IO) {
            repeat(5) { repository.saveSession(session("cookie-$it")) }

            try {
                repository.saveSession(session("cookie-6"))
                fail("A sixth account must be rejected")
            } catch (_: AccountLimitException) {
                // Expected.
            }
            val first = database.accountDao().accountByBinggan("cookie-0")!!
            val secrets = database.accountDao().secrets(first.id)!!
            assertFalse(secrets.encryptedAccessToken.contains("access-cookie-0"))
            assertFalse(secrets.encryptedRefreshToken.contains("refresh-cookie-0"))
            assertEquals("access-cookie-0", repository.decryptedTokens(first.id)?.accessToken)

            repository.removeOffline(first)
            assertNull(database.accountDao().accountByBinggan("cookie-0"))
            assertNotNull(database.accountDao().pendingRevocations().single())
        }
    }

    @Test
    fun assignsUpdatesAndPreservesAccountAliases() = runBlocking {
        withContext(Dispatchers.IO) {
            assertTrue(repository.saveSession(session("cookie-1")).isNew)
            val first = database.accountDao().accountByBinggan("cookie-1")!!
            assertEquals("饼干#1", first.alias)

            repository.saveSession(session("cookie-2"))
            val second = database.accountDao().accountByBinggan("cookie-2")!!
            assertEquals("饼干#2", second.alias)

            repository.updateAlias(first.id, "  常用  ")
            repository.updateAlias(second.id, "常用")
            assertEquals("常用", database.accountDao().accountByBinggan("cookie-1")?.alias)
            assertEquals("常用", database.accountDao().accountByBinggan("cookie-2")?.alias)

            repository.saveSession(session("cookie-3"))
            assertEquals(
                "饼干#1",
                database.accountDao().accountByBinggan("cookie-3")?.alias,
            )

            assertFalse(repository.saveSession(session("cookie-1").copy(accessToken = "refreshed")).isNew)
            assertEquals("常用", database.accountDao().accountByBinggan("cookie-1")?.alias)
        }
    }

    @Test
    fun tabsAreGloballyLimitedAndCanSwitchAccountsWithoutStaleStateOverwrite() = runBlocking {
        withContext(Dispatchers.IO) {
            val firstAccount = repository.saveSession(session("first")).accountId
            val secondAccount = repository.saveSession(session("second")).accountId
            val tabs = BrowserTabRepository(database, nowMillis = { 500L })
            val firstTab = tabs.create(firstAccount, "/thread/1")
            repeat(9) { tabs.create(if (it % 2 == 0) firstAccount else secondAccount) }

            try {
                tabs.create(secondAccount)
                fail("The global eleventh tab must be rejected")
            } catch (_: TabLimitException) {
                // Expected.
            }

            val switched = tabs.switchAccount(firstTab, secondAccount, "/thread/1")
            tabs.save(
                firstTab,
                com.cpttmm.app.webview.RestorableWebViewState(
                    path = "/stale",
                    title = "旧页面",
                    scrollY = 999,
                ),
            )
            val stored = database.accountDao().tabs().first { it.id == firstTab.id }

            assertEquals(secondAccount, switched.accountId)
            assertEquals(secondAccount, stored.accountId)
            assertEquals("/thread/1", stored.path)
            assertEquals("小火锅", stored.title)
            assertEquals(0, stored.scrollY)
        }
    }

    @Test
    fun closingCurrentTabReturnsTheMostRecentlyUsedGlobalTab() = runBlocking {
        withContext(Dispatchers.IO) {
            var now = 1L
            val firstAccount = repository.saveSession(session("first")).accountId
            val secondAccount = repository.saveSession(session("second")).accountId
            val tabs = BrowserTabRepository(database, nowMillis = { now++ })
            val older = tabs.create(firstAccount)
            val current = tabs.create(secondAccount)

            assertEquals(older.id, tabs.close(current)?.id)
            assertNull(tabs.close(older))
        }
    }

    @Test
    fun clearingAllTabsKeepsAccountsAndSelectedAccountStartsAtHome() = runBlocking {
        withContext(Dispatchers.IO) {
            val firstAccount = repository.saveSession(session("first")).accountId
            val secondAccount = repository.saveSession(session("second")).accountId
            val tabs = BrowserTabRepository(database, nowMillis = { 500L })
            tabs.create(firstAccount, "/thread/1")
            tabs.create(secondAccount, "/thread/2")

            tabs.clearAll()

            assertTrue(database.accountDao().tabs().isEmpty())
            assertNotNull(database.accountDao().accountByBinggan("first"))
            val home = tabs.ensureForAccount(secondAccount)
            assertEquals(secondAccount, home.accountId)
            assertEquals("/", home.path)
            assertEquals("小火锅", home.title)
            assertEquals(1, database.accountDao().tabs().size)
        }
    }

    @Test
    fun pendingRevocationIsDeletedOnlyAfterServerLogoutSucceeds() = runBlocking {
        withContext(Dispatchers.IO) {
            val accountId = repository.saveSession(session("cookie")).accountId
            val account = database.accountDao().accountByBinggan("cookie")!!
            repository.removeOffline(account)
            val api = RecordingApi()
            val processor = PendingRevocationProcessor(
                database = database,
                cipher = TestCipher(),
                api = api,
                domain = { AppDomain.FALLBACK },
            )

            assertTrue(processor.process())
            assertEquals(listOf(AppDomain.FALLBACK to "refresh-cookie"), api.logouts)
            assertTrue(database.accountDao().pendingRevocations().isEmpty())
            assertNull(repository.decryptedTokens(accountId))
        }
    }

    @Test
    fun failedServerLogoutKeepsEncryptedRevocationQueued() = runBlocking {
        withContext(Dispatchers.IO) {
            val accountId = repository.saveSession(session("cookie")).accountId
            repository.removeOffline(database.accountDao().accountByBinggan("cookie")!!)
            val processor = PendingRevocationProcessor(
                database = database,
                cipher = TestCipher(),
                api = RecordingApi(failLogout = true),
                domain = { AppDomain.PRIMARY },
            )

            assertFalse(processor.process())
            val queued = database.accountDao().pendingRevocations().single()
            assertEquals(accountId, queued.accountId)
            assertFalse(queued.encryptedRefreshToken.contains("refresh-cookie"))
        }
    }

    @Test
    fun invalidatingAnUncertainRefreshRemovesBothLocalTokens() = runBlocking {
        withContext(Dispatchers.IO) {
            val accountId = repository.saveSession(session("cookie")).accountId

            repository.invalidateSession(accountId)

            assertNull(repository.decryptedTokens(accountId))
            assertNotNull(database.accountDao().accountByBinggan("cookie"))
        }
    }

    @Test
    fun refreshReturnsAndPersistsTheNewAccessToken() = runBlocking {
        withContext(Dispatchers.IO) {
            val accountId = repository.saveSession(session("cookie")).accountId
            val refreshed = session("cookie").copy(
                accessToken = "refreshed-access",
                refreshToken = "refreshed-refresh",
            )
            val context = ApplicationProvider.getApplicationContext<android.content.Context>()
            val auth = MobileAuthCoordinator(
                api = RecordingApi(refreshedSession = refreshed),
                accounts = repository,
                preferences = GlobalPreferencesRepository(context),
                registrationDeviceId = RegistrationDeviceIdProvider(context),
            )

            val accessToken = auth.refresh(accountId, AppDomain.PRIMARY)

            assertEquals("refreshed-access", accessToken)
            assertEquals(
                AccountTokens("refreshed-access", "refreshed-refresh"),
                repository.decryptedTokens(accountId),
            )
        }
    }

    @Test
    fun passwordChangeRotatesOnlyTheSelectedAccount() = runBlocking {
        withContext(Dispatchers.IO) {
            val accountId = repository.saveSession(session("cookie")).accountId
            val refreshed = session("cookie").copy(
                accessToken = "refreshed-access",
                refreshToken = "refreshed-refresh",
            )
            val context = ApplicationProvider.getApplicationContext<android.content.Context>()
            val auth = MobileAuthCoordinator(
                api = RecordingApi(refreshedSession = refreshed),
                accounts = repository,
                preferences = GlobalPreferencesRepository(context),
                registrationDeviceId = RegistrationDeviceIdProvider(context),
            )

            val other = repository.saveSession(session("other")).accountId
            var updated = ""
            val accessToken = auth.changePassword(accountId, AppDomain.PRIMARY, "old", "new") { updated = it }
            assertEquals("refreshed-access", updated)
            assertEquals(AccountTokens("access-other", "refresh-other"), repository.decryptedTokens(other))

            assertEquals("changed-access", accessToken)
            assertEquals(
                AccountTokens("changed-access", "changed-refresh"),
                repository.decryptedTokens(accountId),
            )
        }
    }

    private fun session(binggan: String): MobileSessionData {
        return MobileSessionData(
            binggan = binggan,
            accessToken = "access-$binggan",
            accessExpiresAt = Instant.ofEpochMilli(1_000),
            refreshToken = "refresh-$binggan",
            idleExpiresAt = Instant.ofEpochMilli(2_000),
        )
    }

    private class TestCipher : TokenCipher {
        override fun encrypt(plaintext: String, accountId: String): String =
            plaintext.reversed() + ":" + accountId

        override fun decrypt(ciphertext: String, accountId: String): String =
            ciphertext.removeSuffix(":" + accountId).reversed()
    }

    @Test
    fun lateRotationCannotOverwriteOtherAccountsOrRestoreRemovedCredentials() = runBlocking {
        val original = session("cookie")
        val id = repository.saveSession(original).accountId
        val old = repository.decryptedTokens(id)!!
        val other = repository.saveSession(session("other")).accountId
        assertTrue(runCatching { repository.rotateSession(id, old, session("other")) }.isFailure)
        assertEquals(AccountTokens("access-other", "refresh-other"), repository.decryptedTokens(other))
        repository.saveSession(original.copy(accessToken = "new"))
        repository.invalidateSession(id, old)
        assertTrue(runCatching { repository.rotateSession(id, old, original) }.isFailure)
        assertEquals("new", repository.decryptedTokens(id)?.accessToken)
        repository.removeLocal(database.accountDao().accountByBinggan("cookie")!!)
        assertTrue(runCatching { repository.rotateSession(id, old, original) }.isFailure)
        assertNull(database.accountDao().accountByBinggan("cookie"))
    }

    private class RecordingApi(
        private val failLogout: Boolean = false,
        private val refreshedSession: MobileSessionData? = null,
    ) : MobileApi {
        val logouts = mutableListOf<Pair<AppDomain, String>>()

        override suspend fun login(
            domain: AppDomain,
            binggan: String,
            password: String?,
            installationId: String,
            deviceName: String,
            appVersion: String,
        ): MobileSessionData = error("not used")

        override suspend fun register(
            domain: AppDomain,
            registrationDeviceDigest: String,
            installationId: String,
            deviceName: String,
            appVersion: String,
        ): MobileSessionData = error("not used")

        override suspend fun registrationStatus(domain: AppDomain): RegistrationStatus = error("not used")

        override suspend fun refresh(domain: AppDomain, refreshToken: String): MobileSessionData =
            refreshedSession ?: error("not used")

        override suspend fun changePassword(domain: AppDomain, access: String, refresh: String, old: String, password: String): MobileSessionData {
            assertEquals("refreshed-access", access)
            assertEquals("refreshed-refresh", refresh)
            return refreshedSession!!.copy(accessToken = "changed-access", refreshToken = "changed-refresh")
        }

        override suspend fun logout(domain: AppDomain, refreshToken: String) {
            if (failLogout) error("offline")
            logouts += domain to refreshToken
        }

        override suspend fun version(domain: AppDomain): MobileReleaseInfo = error("not used")
    }
}
