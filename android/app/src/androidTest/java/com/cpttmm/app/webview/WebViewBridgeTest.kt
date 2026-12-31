package com.cpttmm.app.webview

import android.content.Context
import androidx.test.core.app.ActivityScenario
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.cpttmm.app.BuildConfig
import com.cpttmm.app.MainActivity
import com.cpttmm.app.data.local.AccountEntity
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import java.util.UUID
import java.util.concurrent.CountDownLatch
import java.util.concurrent.TimeUnit

@RunWith(AndroidJUnit4::class)
class WebViewBridgeTest {
    @Test
    fun trustedMainPageExchangesMessagesWithItsExactOrigin() {
        val bootstrapReceived = CountDownLatch(1)
        val themeReceived = CountDownLatch(1)
        var sourceOrigin: String? = null
        var userAgent: String? = null
        lateinit var host: WebViewHost
        val scenario = ActivityScenario.launch(MainActivity::class.java)

        scenario.onActivity { activity ->
            host = host(
                context = activity,
                onBridgeMessage = { message ->
                    sourceOrigin = message.sourceOrigin
                    when (JSONObject(message.data).optString("type")) {
                        "authBootstrapRequested" -> {
                            message.reply(authBootstrap())
                            bootstrapReceived.countDown()
                        }
                        "themeChanged" -> themeReceived.countDown()
                    }
                },
            )
            userAgent = host.view.settings.userAgentString
            activity.setContentView(host.view)
            loadTrustedBridgePage(host)
        }

        try {
            assertTrue(bootstrapReceived.await(10, TimeUnit.SECONDS))
            assertTrue(themeReceived.await(10, TimeUnit.SECONDS))
            assertEquals(BuildConfig.DEVELOPMENT_SERVER_ORIGIN, sourceOrigin)
            assertTrue("User-Agent was $userAgent", userAgent.orEmpty().contains(WebViewHost.USER_AGENT_MARKER))
        } finally {
            scenario.onActivity { host.destroy(saveState = false) }
            scenario.close()
        }
    }

    @Test
    fun trustedPageReceivesOnlyAccessAfterRotationAndLateReplyIsIgnored() {
        val ready = CountDownLatch(1)
        val updated = CountDownLatch(1)
        lateinit var host: WebViewHost
        lateinit var pending: WebBridgeMessage
        val scenario = ActivityScenario.launch(MainActivity::class.java)
        try {
            scenario.onActivity { activity ->
                host = host(activity, onBridgeMessage = { message ->
                    when (JSONObject(message.data).optString("type")) {
                        "authBootstrapRequested" -> message.reply(
                            WebAuthScript.bootstrapMessage("test", "BridgeTest", "initial", emptySet(), "light"),
                        )
                        "ready" -> {
                            pending = message
                            ready.countDown()
                        }
                        "updated" -> updated.countDown()
                    }
                })
                activity.setContentView(host.view)
                val page = TRUSTED_BRIDGE_PAGE.replace(
                    "port.postMessage(JSON.stringify({type:'themeChanged'}));",
                    """
                    if (!message.payload.passwordChangeSupported || message.payload.refreshToken) return;
                    window.addEventListener('cpttmm:auth-updated', e => {
                        if (Object.keys(e.detail).join() === 'accessToken' && e.detail.accessToken === 'rotated')
                            port.postMessage(JSON.stringify({type:'updated'}));
                    });
                    port.postMessage(JSON.stringify({type:'ready'}));
                    """.trimIndent(),
                )
                val origin = BuildConfig.DEVELOPMENT_SERVER_ORIGIN
                host.view.loadDataWithBaseURL(origin, page, "text/html", "UTF-8", origin)
            }
            assertTrue(ready.await(10, TimeUnit.SECONDS))
            scenario.onActivity { host.updateAccessToken("rotated") }
            assertTrue(updated.await(10, TimeUnit.SECONDS))
            scenario.onActivity {
                host.destroy(saveState = false)
                pending.reply("""{"type":"passwordResult","ok":true}""")
            }
        } finally {
            scenario.onActivity { host.destroy(saveState = false) }
            scenario.close()
        }
    }

    @Test
    fun reloadRebuildsTheChannel() {
        val firstMessage = CountDownLatch(1)
        val secondMessage = CountDownLatch(1)
        var bootstrapCount = 0
        lateinit var host: WebViewHost
        val scenario = ActivityScenario.launch(MainActivity::class.java)

        scenario.onActivity { activity ->
            host = host(context = activity, onBridgeMessage = { message ->
                if (JSONObject(message.data).optString("type") != "authBootstrapRequested") return@host
                bootstrapCount += 1
                message.reply(authBootstrap())
                if (bootstrapCount == 1) firstMessage.countDown() else secondMessage.countDown()
            })
            activity.setContentView(host.view)
            loadTrustedBridgePage(host)
        }

        try {
            assertTrue(firstMessage.await(10, TimeUnit.SECONDS))
            scenario.onActivity { host.reload() }
            assertTrue(secondMessage.await(10, TimeUnit.SECONDS))
        } finally {
            scenario.onActivity { host.destroy(saveState = false) }
            scenario.close()
        }
    }

    @Test
    fun retriesHandshakeWhenPageInstallsListenerAfterLoadAndAcknowledgesThePort() {
        val bootstrapReceived = CountDownLatch(1)
        lateinit var host: WebViewHost
        val scenario = ActivityScenario.launch(MainActivity::class.java)

        scenario.onActivity { activity ->
            host = host(context = activity, onBridgeMessage = { message ->
                if (JSONObject(message.data).optString("type") == "authBootstrapRequested") {
                    bootstrapReceived.countDown()
                }
            })
            activity.setContentView(host.view)
            host.view.loadDataWithBaseURL(
                BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
                DELAYED_TRUSTED_BRIDGE_PAGE,
                "text/html",
                "UTF-8",
                BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
            )
        }

        try {
            assertTrue(bootstrapReceived.await(7, TimeUnit.SECONDS))
        } finally {
            scenario.onActivity { host.destroy(saveState = false) }
            scenario.close()
        }
    }

    @Test
    fun pageWithoutAckCannotSelectCandidateWithABusinessMessage() {
        val bridgeMessageReceived = CountDownLatch(1)
        lateinit var host: WebViewHost
        val scenario = ActivityScenario.launch(MainActivity::class.java)

        scenario.onActivity { activity ->
            host = host(
                context = activity,
                onBridgeMessage = { bridgeMessageReceived.countDown() },
            )
            activity.setContentView(host.view)
            host.view.loadDataWithBaseURL(
                BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
                UNACKNOWLEDGED_TRUSTED_BRIDGE_PAGE,
                "text/html",
                "UTF-8",
                BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
            )
        }

        try {
            assertFalse(bridgeMessageReceived.await(2, TimeUnit.SECONDS))
        } finally {
            scenario.onActivity { host.destroy(saveState = false) }
            scenario.close()
        }
    }

    @Test
    fun pageFinishedPerformsFinalHandshakeAfterRetryBudgetIsExhausted() {
        val pageReady = CountDownLatch(1)
        val bootstrapReceived = CountDownLatch(1)
        lateinit var host: WebViewHost
        val scenario = ActivityScenario.launch(MainActivity::class.java)

        scenario.onActivity { activity ->
            host = host(
                context = activity,
                onBridgeMessage = { message ->
                    if (JSONObject(message.data).optString("type") == "authBootstrapRequested") {
                        bootstrapReceived.countDown()
                    }
                },
                onTitleChanged = { if (it == "ready") pageReady.countDown() },
            )
            activity.setContentView(host.view)
            host.view.loadDataWithBaseURL(
                BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
                "<html><head><title>ready</title></head><body></body></html>",
                "text/html",
                "UTF-8",
                BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
            )
        }

        try {
            assertTrue(pageReady.await(5, TimeUnit.SECONDS))
            scenario.onActivity {
                repeat(25) {
                    host.view.webViewClient.onPageCommitVisible(
                        host.view,
                        BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
                    )
                }
                host.view.evaluateJavascript(INSTALL_TRUSTED_BRIDGE_LISTENER) {
                    host.view.webViewClient.onPageFinished(
                        host.view,
                        BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
                    )
                }
            }
            assertTrue(bootstrapReceived.await(5, TimeUnit.SECONDS))
        } finally {
            scenario.onActivity { host.destroy(saveState = false) }
            scenario.close()
        }
    }

    @Test
    fun rejectsExternalOriginsAndClosesThePortOnDestroy() {
        val externalPageSettled = CountDownLatch(1)
        var bridgeMessages = 0
        lateinit var host: WebViewHost
        val scenario = ActivityScenario.launch(MainActivity::class.java)

        scenario.onActivity { activity ->
            host = host(
                context = activity,
                onBridgeMessage = { bridgeMessages += 1 },
                onTitleChanged = { if (it == "rejected") externalPageSettled.countDown() },
            )
            activity.setContentView(host.view)
            host.view.loadDataWithBaseURL(
                "https://example.com",
                "<html><head><title>loading</title></head><body><script>" +
                    "let received=false;window.addEventListener('message',()=>received=true);" +
                    "setTimeout(()=>document.title=received?'unexpected':'rejected',250)" +
                    "</script></body></html>",
                "text/html",
                "UTF-8",
                "https://example.com",
            )
        }

        assertTrue(externalPageSettled.await(5, TimeUnit.SECONDS))
        assertEquals(0, bridgeMessages)
        scenario.onActivity { host.destroy(saveState = false) }

        val trustedMessage = CountDownLatch(1)
        scenario.onActivity { activity ->
            host = host(context = activity, onBridgeMessage = { message ->
                if (JSONObject(message.data).optString("type") != "authBootstrapRequested") return@host
                trustedMessage.countDown()
            })
            activity.setContentView(host.view)
            loadTrustedBridgePage(host)
        }
        assertTrue(trustedMessage.await(10, TimeUnit.SECONDS))
        scenario.onActivity { host.destroy(saveState = false) }
        scenario.close()
    }

    private fun authBootstrap() =
        "{\"type\":\"authBootstrap\",\"payload\":{" +
            "\"storageNamespace\":\"bridge-test\"," +
            "\"binggan\":\"BridgeTest\"," +
            "\"accessToken\":\"access-token\"," +
            "\"pendingStorageNamespaces\":[]}}"

    private fun loadTrustedBridgePage(host: WebViewHost) {
        host.view.loadDataWithBaseURL(
            BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
            TRUSTED_BRIDGE_PAGE,
            "text/html",
            "UTF-8",
            BuildConfig.DEVELOPMENT_SERVER_ORIGIN,
        )
    }

    private fun host(
        context: Context,
        onBridgeMessage: (WebBridgeMessage) -> Unit = {},
        onTitleChanged: (String) -> Unit = {},
    ) = WebViewHost(
        context = context,
        account = AccountEntity(
            id = UUID.randomUUID().toString(),
            binggan = "BridgeTest",
            alias = "饼干#1",
            storageNamespace = "bridge-${UUID.randomUUID()}",
            cachedThemeName = null,
            accessExpiresAtMillis = Long.MAX_VALUE,
            idleExpiresAtMillis = Long.MAX_VALUE,
            lastUsedAtMillis = 0,
        ),
        accessToken = "access-token",
        onExternalNavigation = {},
        onBridgeMessage = onBridgeMessage,
        onSaveState = {},
        onPathChanged = {},
        onTitleChanged = onTitleChanged,
        onOpenNewTab = {},
        onLongPressTarget = {},
        onMainFrameError = {},
        onShowFileChooser = { _, _ -> false },
        onDownloadFailure = {},
    )

    private companion object {
        const val TRUSTED_BRIDGE_PAGE =
            "<html><body><script>" +
                "window.addEventListener('message',event=>{" +
                "if(event.data!=='cpttmm:bridge-port-v1'||event.ports.length!==1)return;" +
                "const port=event.ports[0];" +
                "port.onmessage=event=>{" +
                "const message=JSON.parse(event.data);" +
                "if(message.type==='authBootstrap'){" +
                "port.postMessage(JSON.stringify({type:'themeChanged'}));" +
                "}};" +
                "port.start();" +
                "port.postMessage('cpttmm:bridge-ready-v1');" +
                "port.postMessage(JSON.stringify({type:'authBootstrapRequested'}));" +
                "});" +
                "</script></body></html>"

        const val DELAYED_TRUSTED_BRIDGE_PAGE =
            "<html><body><script>let accepted=false;" +
                "setTimeout(()=>window.addEventListener('message',event=>{" +
                "if(accepted||event.data!=='cpttmm:bridge-port-v1'||" +
                "event.ports.length!==1)return;accepted=true;" +
                "const port=event.ports[0];port.start();" +
                "port.postMessage('cpttmm:bridge-ready-v1');" +
                "setTimeout(()=>port.postMessage(JSON.stringify({" +
                "type:'authBootstrapRequested'})),1000);" +
                "}),3000);" +
                "</script></body></html>"

        const val UNACKNOWLEDGED_TRUSTED_BRIDGE_PAGE =
            "<html><body><script>let accepted=false;" +
                "window.addEventListener('message',event=>{" +
                "if(accepted||event.data!=='cpttmm:bridge-port-v1'||" +
                "event.ports.length!==1)return;accepted=true;" +
                "const port=event.ports[0];port.start();" +
                "port.postMessage(JSON.stringify({type:'authBootstrapRequested'}));" +
                "});</script></body></html>"

        const val INSTALL_TRUSTED_BRIDGE_LISTENER =
            "window.addEventListener('message',event=>{" +
                "if(event.data!=='cpttmm:bridge-port-v1'||event.ports.length!==1)return;" +
                "const port=event.ports[0];port.start();" +
                "port.postMessage('cpttmm:bridge-ready-v1');" +
                "port.postMessage(JSON.stringify({type:'authBootstrapRequested'}));" +
                "},{once:true});"
    }
}
