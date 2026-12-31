import { mockSession } from './fixtures/session';
import { expect, test, type Page, type Request } from '@playwright/test';
import { installMessagePortAndroidBridge } from './fixtures/androidBridge';

const userData = {
    binggan: {
        admin: 0,
        admin_forums: [],
        nickname: 'android-user',
        coin: 0,
        coin_in_bank: 0,
        use_pingbici: false,
        new_msg: false,
        user_lv: 0,
        locked_ttl: 0,
    },
    my_battle_chara: [],
    pingbici: {
        content_pingbici: [],
        fjf_pingbici: [],
        title_pingbici: [],
    },
    my_emoji_version: null,
    emoji_excluded: [],
};

async function installAndroidBridge(page: Page, userCustom?: Record<string, unknown>) {
    await page.addInitScript((storedUserCustom) => {
        const storageKey = 'cpttmm:image-upload:user_custom';
        if (storedUserCustom && localStorage.getItem(storageKey) === null) {
            localStorage.setItem(storageKey, JSON.stringify(storedUserCustom));
        }
    }, userCustom);
    await installMessagePortAndroidBridge(page, {
        storageNamespace: 'image-upload',
        binggan: 'android_binggan',
        accessToken: 'android-token',
        pendingStorageNamespaces: [],
    });
}

async function installWebUser(page: Page, userCustom: Record<string, unknown>) {
    await mockSession(page);
    await page.addInitScript((storedUserCustom) => {
        if (localStorage.getItem('user_custom') === null) {
            localStorage.setItem('user_custom', JSON.stringify(storedUserCustom));
        }
    }, userCustom);
}

async function mockAuthenticatedUser(page: Page) {
    await page.route('**/api/user/show', (route) => route.fulfill({
        json: { code: 200, message: 'success', data: userData },
    }));
    await page.route('**/api/user/my_emoji', (route) => route.fulfill({
        json: {
            code: 200,
            message: 'success',
            data: {
                my_emoji_version: null,
                my_emoji: [],
            },
        },
    }));
}

async function mockUserCenter(page: Page) {
    await mockAuthenticatedUser(page);
    await page.route('**/api/user/show_medals', (route) => route.fulfill({
        json: { code: 200, message: 'success', data: [] },
    }));
    await page.route('**/api/user/show_medal_progress', (route) => route.fulfill({
        json: { code: 200, message: 'success', data: {} },
    }));
}

async function mockThreadPage(page: Page, forumId: number) {
    await mockAuthenticatedUser(page);
    const forum = {
        id: forumId,
        sub_id: 0,
        name: forumId === 419 ? '419版' : '综合版',
        description: 'test forum',
        status: 1,
        is_anonymous: 0,
        accessible_coin: 0,
        is_nissin: 0,
        banners: [],
        default_heads: 0,
        deleted_at: null,
    };
    const thread = {
        id: 123,
        sub_id: 0,
        forum_id: forumId,
        vote_question_id: null,
        gamble_question_id: null,
        crowd_id: null,
        hongbao_id: null,
        nickname: null,
        title: '图片上传测试',
        sub_title: '',
        random_heads_group: 1,
        posts_num: 1,
        title_color: null,
        anti_jingfen: false,
        nissin_date: null,
        has_nissined: false,
        can_battle: false,
        is_delay: false,
        locked_by_coin: 0,
        is_private: false,
        created_at: '2026-08-04 12:00:00',
        updated_at: '2026-08-04 12:00:00',
    };
    const post = {
        id: 1000,
        created_at: '2026-08-04 12:00:00',
        is_deleted: 0,
        thread_id: 123,
        battle_id: null,
        hongbao_id: null,
        floor: 0,
        random_head: 0,
        created_by_admin: 0,
        content: '测试正文',
        nickname: '测试用户',
        is_your_post: false,
        hongbao_data: null,
    };

    await page.route('**/api/forums/', (route) => route.fulfill({
        json: { code: 200, message: 'success', data: [forum] },
    }));
    await page.route('**/api/loudspeaker/show**', (route) => route.fulfill({
        json: { code: 200, message: 'success', data: [] },
    }));
    await page.route('**/api/threads/123**', (route) => route.fulfill({
        json: {
            code: 200,
            message: 'success',
            data: {
                forum_data: forum,
                thread_data: thread,
                posts_data: { currentPage: 1, lastPage: 1, data: [post] },
                your_post_floors: [],
                watermark_string: 'test-watermark',
            },
        },
    }));
}

function imageFile() {
    return {
        name: 'photo.png',
        mimeType: 'image/png',
        buffer: Buffer.from('test-image'),
    };
}

async function selectGeneralSettings(page: Page) {
    await page.goto('/user-center', { waitUntil: 'domcontentloaded' });
    await page.getByText('一般设定', { exact: true }).click();
}

function storedUserCustom(page: Page) {
    return page.evaluate(() => JSON.parse(
        localStorage.getItem('cpttmm:image-upload:user_custom') ??
        localStorage.getItem('user_custom') ??
        '{}',
    ));
}

function multipartText(request: Request) {
    return request.postDataBuffer()?.toString('utf8') ?? '';
}

test.describe('image host preferences', () => {
    test('migrates the legacy host to web and initializes Android to ImgIMG', async ({ page }) => {
        await page.addInitScript(() => {
            localStorage.setItem('user_custom', JSON.stringify({ imgHost: 'imgimg' }));
        });

        await page.goto('/', { waitUntil: 'domcontentloaded' });

        await expect.poll(() => storedUserCustom(page)).toMatchObject({
            imgHostWeb: 'imgimg',
            imgHostAndroid: 'imgimg',
        });
        expect((await storedUserCustom(page)).imgHost).toBeUndefined();
    });

    test('Android shows three hosts and persists independently', async ({ page }) => {
        await installAndroidBridge(page, { imgHostWeb: 'freeimage' });
        await mockUserCenter(page);
        await selectGeneralSettings(page);

        const hostSelect = page.getByTestId('image-host-select');
        await expect(hostSelect).toContainText('imgimg');
        await hostSelect.click();
        const options = page.locator('.n-base-select-option');
        await expect(options).toHaveCount(3);
        await expect(options.filter({ hasText: 'picui' })).toBeVisible();
        await expect(options.filter({ hasText: 'imgimg' })).toBeVisible();
        await options.filter({ hasText: 'URUSAI' }).click();

        await expect.poll(() => storedUserCustom(page)).toMatchObject({
            imgHostWeb: 'freeimage',
            imgHostAndroid: 'urusai',
        });
        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.getByText('一般设定', { exact: true }).click();
        await expect(page.getByTestId('image-host-select')).toContainText('URUSAI');
    });

    test('web shows five hosts and leaves the Android preference unchanged', async ({ page }) => {
        await installWebUser(page, { imgHostWeb: 'imgbb', imgHostAndroid: 'imgimg' });
        await mockUserCenter(page);
        await selectGeneralSettings(page);

        const hostSelect = page.getByTestId('image-host-select');
        await expect(hostSelect).toContainText('imgbb');
        await hostSelect.click();
        const options = page.locator('.n-base-select-option');
        await expect(options).toHaveCount(5);
        await expect(options).toContainText(['(推荐)imgbb', 'Freeimage', 'imgimg', 'picui', 'URUSAI']);
        await options.filter({ hasText: 'URUSAI' }).click();

        await expect.poll(() => storedUserCustom(page)).toMatchObject({
            imgHostWeb: 'urusai',
            imgHostAndroid: 'imgimg',
        });
        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.getByText('一般设定', { exact: true }).click();
        await expect(page.getByTestId('image-host-select')).toContainText('URUSAI');
    });
});

test.describe('Android image upload', () => {
    for (const host of [
        { preference: 'picui', endpoint: 'https://picui.cn/api/v1/upload', url: 'https://cdn.test/picui.png' },
        { preference: 'imgimg', endpoint: 'https://imgimg.cc/api/v1/upload', url: 'https://cdn.test/imgimg.png' },
    ] as const) {
        test(`uploads multipart to ${host.preference} and inserts at the saved selection`, async ({ page }) => {
            await installAndroidBridge(page, { imgHostWeb: 'imgbb', imgHostAndroid: host.preference });
            await mockThreadPage(page, 1);
            let uploadBody = '';
            await page.route(host.endpoint, (route) => {
                uploadBody = multipartText(route.request());
                return route.fulfill({
                    json: { status: true, message: 'success', data: { links: { url: host.url } } },
                });
            });
            await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });

            const content = page.locator('#content-input');
            await content.fill('before after');
            await content.evaluate((element) => {
                const textarea = element as HTMLTextAreaElement;
                textarea.focus();
                textarea.setSelectionRange(7, 7);
                textarea.dispatchEvent(new Event('select', { bubbles: true }));
            });
            await page.locator('input[type="file"][accept="image/*"]').setInputFiles(imageFile());

            await expect(content).toHaveValue(`before [img]${host.url}[/img]after`);
            expect(uploadBody).toContain('name="file"');
            expect(uploadBody).toContain('photo.png');
            await expect(content).toBeFocused();
        });
    }

    test('forum 419 uses the authenticated backend without free hosts or PUP', async ({ page }) => {
        await installAndroidBridge(page, { imgHostWeb: 'imgbb', imgHostAndroid: 'picui' });
        await mockThreadPage(page, 419);
        const freeHostRequests: string[] = [];
        page.on('request', (request) => {
            if (/picui\.cn|imgimg\.cc|upload\.js|pup\.js/.test(request.url())) {
                freeHostRequests.push(request.url());
            }
        });
        let backendBody = '';
        await page.route('**/api/img_upload', (route) => {
            backendBody = multipartText(route.request());
            return route.fulfill({
                json: { code: 200, message: 'success', data: { file_url: 'https://self.test/419.png' } },
            });
        });
        await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });

        const content = page.locator('#content-input');
        await content.fill('419:');
        await page.locator('input[type="file"][accept="image/*"]').setInputFiles(imageFile());

        await expect(content).toHaveValue("419:[img]https://self.test/419.png[/img]");
        expect(backendBody).not.toContain('name="binggan"');
        expect(backendBody).not.toContain('android_binggan');
        expect(backendBody).toContain('name="forum_id"');
        expect(backendBody).toContain('419');
        expect(backendBody).toContain('name="thread_id"');
        expect(backendBody).toContain('123');
        expect(backendBody).toContain('name="mode"');
        expect(backendBody).toContain('img');
        expect(freeHostRequests).toEqual([]);
        await expect(page.locator('#image-upload-js')).toHaveCount(0);
    });

    test('cancelled and failed uploads do not change the body', async ({ page }) => {
        await installAndroidBridge(page, { imgHostWeb: 'imgbb', imgHostAndroid: 'picui' });
        await mockThreadPage(page, 1);
        await page.route('https://picui.cn/api/v1/upload', (route) => route.fulfill({
            json: { status: false, message: 'upload failed', data: {} },
        }));
        await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });

        const content = page.locator('#content-input');
        const fileInput = page.locator('input[type="file"][accept="image/*"]');
        await content.fill('unchanged');
        await fileInput.setInputFiles([]);
        await expect(content).toHaveValue('unchanged');
        await fileInput.setInputFiles(imageFile());
        await expect(page.getByText('upload failed', { exact: true })).toBeVisible();
        await expect(content).toHaveValue('unchanged');
    });
});

for (const platform of ['web', 'Android'] as const) {
    test.describe(`${platform} URUSAI image upload`, () => {
        const endpoint = 'https://api-v1-t2-upload.urusai.cc/';
        const imageUrl = 'https://i.urusai.cc/test.png';

        test.beforeEach(async ({ page }) => {
            await page.route(endpoint, (route) => route.abort('blockedbyclient'));
            if (platform === 'Android') {
                await installAndroidBridge(page, { imgHostWeb: 'freeimage', imgHostAndroid: 'urusai' });
            } else {
                await installWebUser(page, { imgHostWeb: 'urusai', imgHostAndroid: 'picui' });
            }
            await mockThreadPage(page, 1);
        });

        test('uploads only the file anonymously and inserts the direct URL at the saved selection', async ({ page, context }) => {
            await context.addCookies([{
                name: 'urusai-session',
                value: 'must-not-be-sent',
                domain: 'api-v1-t2-upload.urusai.cc',
                path: '/',
                secure: true,
                sameSite: 'None',
            }]);
            let uploadBody = '';
            let uploadHeaders: Record<string, string> = {};
            await page.route(endpoint, async (route) => {
                uploadBody = multipartText(route.request());
                uploadHeaders = await route.request().allHeaders();
                await route.fulfill({
                    json: { status: 'success', message: 'uploaded', data: { url_direct: imageUrl } },
                });
            });
            await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });

            const content = page.locator('#content-input');
            await content.fill('before after');
            await content.evaluate((element) => {
                const textarea = element as HTMLTextAreaElement;
                textarea.focus();
                textarea.setSelectionRange(7, 7);
                textarea.dispatchEvent(new Event('select', { bubbles: true }));
            });
            await page.locator('input[type="file"][accept="image/*"]').setInputFiles(imageFile());

            await expect(content).toHaveValue(`before [img]${imageUrl}[/img]after`);
            await expect(content).toBeFocused();
            expect(uploadHeaders['content-type']).toContain('multipart/form-data; boundary=');
            expect(uploadHeaders.authorization).toBeUndefined();
            expect(uploadHeaders.cookie).toBeUndefined();
            expect(uploadBody).toContain('name="file"; filename="photo.png"');
            expect(uploadBody.match(/Content-Disposition: form-data;/g)).toHaveLength(1);
            await expect(page.locator('#image-upload-js')).toHaveCount(0);
        });

        for (const failure of ['business error', 'missing direct URL', 'network error'] as const) {
            test(`keeps the body after ${failure} and allows retrying the same file`, async ({ page }) => {
                let attempts = 0;
                await page.route(endpoint, (route) => {
                    attempts += 1;
                    if (attempts === 1) {
                        if (failure === 'network error') return route.abort('failed');
                        return route.fulfill({
                            json: failure === 'business error'
                                ? { status: 'error', message: 'upload rejected' }
                                : { status: 'success', message: 'uploaded', data: {} },
                        });
                    }
                    return route.fulfill({
                        json: { status: 'success', message: 'uploaded', data: { url_direct: imageUrl } },
                    });
                });
                await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });

                const content = page.locator('#content-input');
                const fileInput = page.locator('input[type="file"][accept="image/*"]');
                const uploadButton = page.getByRole('button', { name: '上传图片', exact: true });
                await content.fill('unchanged');
                await fileInput.setInputFiles(imageFile());

                const errorMessage = failure === 'business error' ? 'upload rejected'
                    : failure === 'network error' ? '嗷！好像网络出错了。' : '图片上传失败，请重试';
                await expect(page.getByText(errorMessage, { exact: true })).toBeVisible();
                await expect(content).toHaveValue('unchanged');
                await expect(uploadButton).toBeEnabled();
                await fileInput.setInputFiles(imageFile());

                await expect(content).toHaveValue(`unchanged[img]${imageUrl}[/img]`);
                expect(attempts).toBe(2);
                await expect(uploadButton).toBeEnabled();
            });
        }

        test('rejects files over 50MiB before uploading and accepts the exact limit', async ({ page }) => {
            let requests = 0;
            await page.route(endpoint, (route) => {
                requests += 1;
                return route.fulfill({
                    json: { status: 'success', message: 'uploaded', data: { url_direct: imageUrl } },
                });
            });
            await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });
            const fileInput = page.locator('input[type="file"][accept="image/*"]');
            // Playwright limits in-memory payloads to 50MiB; construct the oversized File in the browser.
            const selectSizedImage = (size: number) => fileInput.evaluate((element, fileSize) => {
                const transfer = new DataTransfer();
                transfer.items.add(new File([new Uint8Array(fileSize)], 'large.png', { type: 'image/png' }));
                const input = element as HTMLInputElement;
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }, size);

            await selectSizedImage(50 * 1024 * 1024 + 1);
            await expect(page.getByText('图片大小不能超过50MB喔', { exact: true })).toBeVisible();
            await expect(page.locator('#content-input')).toHaveValue('');
            expect(requests).toBe(0);

            await selectSizedImage(50 * 1024 * 1024);
            await expect(page.locator('#content-input')).toHaveValue(`[img]${imageUrl}[/img]`, { timeout: 30000 });
            expect(requests).toBe(1);
        });

        test('forum 419 keeps using the authenticated backend when URUSAI is selected', async ({ page }) => {
            await mockThreadPage(page, 419);
            const freeHostRequests: string[] = [];
            page.on('request', (request) => {
                if (/urusai\.cc|picui\.cn|imgimg\.cc|upload\.js|pup\.js/.test(request.url())) {
                    freeHostRequests.push(request.url());
                }
            });
            let backendBody = '';
            await page.route('**/api/img_upload', (route) => {
                backendBody = multipartText(route.request());
                return route.fulfill({
                    json: { code: 200, message: 'success', data: { file_url: 'https://self.test/419.png' } },
                });
            });
            await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });
            await expect(page.locator('#content-input')).toBeVisible();
            await page.locator('input[type="file"][accept="image/*"]').setInputFiles(imageFile());

            await expect(page.locator('#content-input')).toHaveValue("[img]https://self.test/419.png[/img]");
            expect(backendBody).not.toContain(platform === 'Android' ? 'android_binggan' : 'web_binggan');
            expect(freeHostRequests).toEqual([]);
            await expect(page.locator('#image-upload-js')).toHaveCount(0);
        });
    });
}

for (const platform of ['web', 'Android'] as const) {
    test(`${platform} keeps the draft when an upload succeeds without an image URL`, async ({ page }) => {
        if (platform === 'web') await installWebUser(page, { imgHostWeb: 'imgimg' });
        else await installAndroidBridge(page, { imgHostAndroid: 'imgimg' });
        await mockThreadPage(page, 1);
        await page.route('https://imgimg.cc/api/v1/upload', route => route.fulfill({
            json: { status: true, data: { links: {} } },
        }));
        await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });
        await page.locator('#content-input').fill('保留草稿');
        await page.locator('input[type="file"][accept="image/*"]').setInputFiles(imageFile());
        await expect(page.getByText('图床未返回有效的图片地址，请重试')).toBeVisible();
        await expect(page.locator('#content-input')).toHaveValue('保留草稿');
    });
}

test.describe('web image upload', () => {
    for (const [host, origin] of [['imgbb', 'https://imgbb.com'], ['freeimage', 'https://freeimage.host']]) {
        test(`${host} inserts uploaded images at the selection as one undoable edit`, async ({ page, context }) => {
            await installWebUser(page, { imgHostWeb: host });
            await mockThreadPage(page, 1);
            await context.route(origin + '/upload', route => route.fulfill({ contentType: 'text/html', body: `<script>
                addEventListener('message', ({ data }) => {
                    if (data.settings.autoInsert !== 'bbcode-embed-medium') return;
                    opener.postMessage({ id: name, message: '[url=https://viewer.test/a][img]https://cdn.test/a.png[/img][/url]\\n[url=https://viewer.test/b][img]https://cdn.test/b.png[/img][/url]' }, '*');
                });
                opener.postMessage({ id: name, requestAction: 'postSettings' }, '*');
            </script>` }));
            await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });
            const content = page.locator('#content-input');
            await content.fill('前中后');
            await content.press('ArrowLeft');
            await content.press('Shift+ArrowLeft');
            await page.getByRole('button', { name: '上传图片' }).click();
            await expect(content).toHaveValue('前[img]https://cdn.test/a.png[/img]\n[img]https://cdn.test/b.png[/img]后');
            await page.getByRole('button', { name: '撤回', exact: true }).click();
            await expect(content).toHaveValue('前中后');
        });
    }

    for (const host of [
        { preference: 'picui', endpoint: 'https://picui.cn/api/v1/upload' },
        { preference: 'imgimg', endpoint: 'https://imgimg.cc/api/v1/upload' },
    ] as const) {
        test(`keeps uploading to ${host.preference}`, async ({ page }) => {
            await installWebUser(page, { imgHostWeb: host.preference });
            await mockThreadPage(page, 1);
            await page.route(host.endpoint, (route) => route.fulfill({
                json: { status: true, message: 'success', data: { links: { url: 'https://cdn.test/legacy.png' } } },
            }));
            await page.goto('/thread/123/1', { waitUntil: 'domcontentloaded' });
            await page.locator('input[type="file"][accept="image/*"]').setInputFiles(imageFile());

            await expect(page.locator('#content-input')).toHaveValue("[img]https://cdn.test/legacy.png[/img]");
        });
    }
});
