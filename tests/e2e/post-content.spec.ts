import { expect, test, type Page } from '@playwright/test';
import { mockPage, context } from './fixtures/thread';

test.beforeEach(async ({ page }) => { await mockPage(page); });

type Row = { content: string, content_version: number, random_head?: number, created_by_admin?: number, battle_id?: number };

async function openThread(page: Page, rows: Row[]) {
    const data = rows.map((row, floor) => ({
        ...context.first_post, floor, id: 101 + floor, thread_id: 10001, created_at: context.thread_data.created_at,
        battle_id: null, hongbao_id: null, hongbao_data: null, is_your_post: floor === 0, ...row,
    }));
    await page.route('**/api/threads/10001?**', route => route.fulfill({ json: { code: 200, data: {
        ...context, posts_data: { currentPage: 1, lastPage: 1, data }, your_post_floors: [0],
    } } }));
    const response = await page.goto('/thread/10001', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#f_0 .post-span').or(page.locator('#f_0').getByText('音视频折叠（点击展开）'))).toBeVisible();
    return response!;
}

test('HTML compatibility, CSP, plain text and BBCode are distinct even for the author', async ({ page }) => {
    const markup = '<b>原文</b><img src="/favicon.ico" onload="document.title=\'unexpected\'">';
    const response = await openThread(page, [
        { content_version: 0, content: markup + '[b]保留[/b]<font color="red">旧排版</font>' },
        { content_version: 0, content: markup },
        { content_version: 1, content: markup + '[b]文字[/b]' },
        { content_version: 2, content: markup + '[b]文字[/b]' },
        { content_version: 9, content: markup },
    ]);
    const policy = response.headers()['content-security-policy'];
    expect(policy).toContain("script-src-attr 'none'");
    expect(policy).not.toMatch(/unsafe-(inline|eval)/);
    await expect(page.locator('#f_0 .post-span b')).toHaveText('原文');
    await expect(page.locator('#f_0 .post-span')).toContainText('[b]保留[/b]');
    await expect(page.locator('#f_0 .post-span font')).toHaveText('旧排版');
    await expect(page.locator('#f_0 .post-span img[onload]')).toHaveCount(1);
    await page.locator('#f_0 .post-span img').dispatchEvent('load');
    await expect(page.locator('#f_1 .post-span img[onload]')).toHaveCount(1);
    await page.locator('#f_1 .post-span img').dispatchEvent('load');
    await expect(page).not.toHaveTitle('unexpected');
    await expect(page.locator('#f_2 .post-span')).toHaveText(markup + '[b]文字[/b]');
    await expect(page.locator('#f_3 .post-span b')).toHaveText('文字');
    await expect(page.locator('#f_3 .post-span')).toContainText(markup);
    await expect(page.locator('#f_4 .post-span')).toHaveText(markup);
    await expect(page.locator('#f_2 .post-span img,#f_3 .post-span img,#f_4 .post-span img')).toHaveCount(0);
    await page.getByRole('button', { name: '屏蔽', exact: true }).hover();
    await page.getByText('关闭装修', { exact: true }).click();
    await expect(page.locator('#f_0 .post-span font, .post-span [onload]')).toHaveCount(0);
    await expect(page.locator('#f_0 .post-span')).toContainText('旧排版');
});

test('limited thread decorations, no-image mode and KeepAlive cleanup', async ({ page }) => {
    const requests: string[] = [];
    await page.route('https://decor.test/**', route => {
        requests.push(new URL(route.request().url()).pathname);
        return route.fulfill({ status: 204 });
    });
    const content = '<style>@import "https://decor.test/import";' +
        'body{background-image:url(https://decor.test/bg);position:fixed}' +
        '.post-item{border-radius:17px} #f_1{background-color:#123456}' +
        '.n-button{background-color:#654321;display:none}' +
        '.pretty{color:#112233} .top-bar{display:none}' +
        'body[class]{background:url(https://decor.test/attribute)}' +
        '.post-item{background-image:image-set("https://decor.test/set" 1x)}</style>' +
        '<b class="pretty" style="position:fixed;cursor:url(https://decor.test/cursor),auto">装饰</b>' +
        '<img src="https://decor.test/first">';
    await openThread(page, [
        { content_version: 3, content },
        { content_version: 2, content: '[img]https://decor.test/photo[/img]' },
    ]);
    await expect(page.locator('#f_0 .post-span b')).toHaveCSS('color', 'rgb(17, 34, 51)');
    await expect(page.locator('#f_0 .post-span b')).not.toHaveCSS('position', 'fixed');
    await expect(page.locator('#f_1')).toHaveCSS('border-radius', '17px');
    await expect(page.locator('#f_1')).toHaveCSS('background-color', 'rgb(18, 52, 86)');
    await expect(page.getByRole('button', { name: '刷新', exact: true })).toHaveCSS('background-color', 'rgb(101, 67, 33)');
    await expect.poll(() => [...requests].sort()).toEqual(['/bg', '/first', '/photo']);
    await page.getByRole('link', { name: '历史', exact: true }).click();
    await expect(page.locator('#revision-0')).toBeVisible();
    await expect(page.locator('body')).toHaveCSS('background-image', 'none');
    await page.evaluate(() => localStorage.setItem('no_image_mode', 'true'));
    requests.length = 0;
    await page.goto('/thread/10001');
    await expect(page.locator('#f_0 .img-svg')).toBeVisible();
    await expect(page.locator('#f_1 .img-svg')).toBeVisible();
    await expect(page.locator('body')).toHaveCSS('background-image', 'none');
    expect(requests).toEqual([]);
    await page.locator('#f_1 .img-svg').click();
    await expect.poll(() => requests).toEqual(['/photo']);
});

test('BBCode formatting, plain code, malformed tags, URLs and literal quotes', async ({ page }) => {
    const content = '[b][i]嵌套[/i][/b][u]划线[/u][s]删除[/s]\n' +
        '[align=center][color=#123456][size=20]颜色[/size][/color][/align]' +
        '[spoiler=展开内容]隐藏[/spoiler][quote]引用 @№0[/quote]' +
        '[url=https://example.org]链接[/url][code][b]代码[/b][/code]' +
        '[img]https://decor.test/photo[/img][emoji]/favicon.ico[/emoji][customemoji]/favicon.ico[/customemoji]' +
        '[url=javascript:void(0)]无效[/url][img]data:,text[/img][size=999]大字[/size]' +
        '[b id=foreign]参数[/b][unknown]文字[/unknown]';
    const deep = '[b]'.repeat(50) + '过深' + '[/b]'.repeat(50);
    await page.route('https://decor.test/**', route => route.fulfill({ status: 204 }));
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content },
        { content_version: 2, content: deep },
        { content_version: 1, content: '引用[/quote][img]https://decor.test/other[/img]' },
    ]);
    const post = page.locator('#f_1 .post-span');
    await expect(post.locator('b i')).toHaveText('嵌套');
    await expect(post.locator('u')).toHaveText('划线');
    await expect(post.locator('s')).toHaveText('删除');
    await expect(post.getByText('颜色', { exact: true })).toHaveCSS('font-size', '20px');
    await expect(post.getByText('颜色', { exact: true })).toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(post.getByText('颜色', { exact: true })).toHaveCSS('text-align', 'center');
    await expect(post.locator('summary')).toHaveText('展开内容');
    await expect(post.locator('.quote-content .highlight')).toHaveText('@№0');
    await expect(post.locator('a')).toHaveAttribute('href', 'https://example.org/');
    await expect(post.locator('code')).toHaveText('[b]代码[/b]');
    await expect(post.locator('img')).toHaveCount(3);
    await expect(post.locator('.emoji-img,.custom-emoji-img')).toHaveCount(2);
    await expect(post.locator('#foreign')).toHaveCount(0);
    await expect(post).toContainText('[size=999]大字[/size]');
    await expect(post).toContainText('[unknown]文字[/unknown]');
    await expect(page.locator('#f_2 .post-span')).toHaveText(deep);
    await page.getByText('№3', { exact: true }).click();
    await expect(page.locator('#content-input')).toHaveValue(/^\[quote\]引用\\\[\/quote\\\]\\\[img\\\]/);
});

test('reply preview matches submitted source and declares version 2', async ({ page }) => {
    await openThread(page, [{ content_version: 0, content: '楼主' }]);
    await page.getByRole('button', { name: '折', exact: true }).click();
    await page.getByRole('button', { name: '插入', exact: true }).click();
    await expect(page.locator('#content-input')).toHaveValue('[spoiler=显示内容]隐藏内容[/spoiler]');
    const source = '[b]新版预览[/b]<b>HTML</b>';
    await page.getByPlaceholder('正文内容').fill(source);
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    await expect(page.locator('.post-span b')).toHaveText('新版预览');
    const request = page.waitForRequest('**/api/posts/create');
    await page.getByRole('button', { name: '提交', exact: true }).click();
    expect((await request).postDataJSON()).toMatchObject({ content: source, content_version: 2 });
});

test('ImgBB uses the current editor format across cached thread and legacy edit pages', async ({ page }) => {
    await page.context().route('https://imgbb.com/upload', route => route.fulfill({
        contentType: 'text/html',
        body: `<script>
            addEventListener('message', () => {
                opener.postMessage({ id: name, message: '[url=https://ibb.co/a][img]https://i.ibb.co/a.png[/img][/url]' }, '*');
                close();
            });
            opener.postMessage({ id: name, requestAction: 'postSettings' }, '*');
        </script>`,
    }));
    await openThread(page, [{ content_version: 0, content: '楼主' }]);
    const upload = page.getByRole('button', { name: '上传图片' });
    const input = page.getByPlaceholder('正文内容');
    await page.getByRole('link', { name: '修改', exact: true }).click();
    await input.fill('');
    await upload.click();
    await expect(input).toHaveValue("<img src='https://i.ibb.co/a.png' />");
    await page.getByRole('button', { name: '返回主题', exact: true }).click();
    await upload.click();
    await expect(input).toHaveValue('[img]https://i.ibb.co/a.png[/img]');
});

test('first post preview allows local styling without affecting the editor or page', async ({ page }) => {
    await openThread(page, [{ content_version: 0, content: '楼主' }]);
    await page.getByRole('link', { name: '修改', exact: true }).click();
    await expect(page.getByPlaceholder('正文内容')).toHaveValue('原始正文');
    const input = page.getByPlaceholder('正文内容');
    await input.fill('');
    await page.getByRole('button', { name: '快捷代码' }).click();
    await page.getByRole('button', { name: '插入', exact: true }).click();
    await expect(input).toHaveValue('<details><summary>显示内容</summary>隐藏内容</details>');
    await input.fill('<style>body{background-color:#123456}textarea{display:none}.n-button{color:#123456}</style>' +
        '<b style="color:#abcdef" onclick="">首楼</b><video src="https://media.test/movie"></video>');
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    await expect(page.locator('.first-post-preview')).toHaveCSS('background-color', 'rgb(18, 52, 86)');
    await expect(page.locator('body')).not.toHaveCSS('background-color', 'rgb(18, 52, 86)');
    await expect(page.getByRole('button', { name: '提交', exact: true })).not.toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(page.locator('.post-span b')).toHaveCSS('color', 'rgb(171, 205, 239)');
    await expect(page.locator('.post-span [onclick]')).toHaveCount(0);
    await expect(page.locator('.post-span video[controls]')).toHaveAttribute('preload', 'none');
    await input.fill('普通正文');
    await expect(page.locator('.first-post-preview')).not.toHaveCSS('background-color', 'rgb(18, 52, 86)');
    await page.getByRole('button', { name: '返回主题', exact: true }).click();
});

test('hongbao results render BBCode and respect image and emoji preferences', async ({ page }) => {
    const image = 'https://i.ibb.co/FqJcnN67/Camera-XHS-1798475502839spectrum-1040g0k03299f7b.jpg';
    await page.route(image, route => route.fulfill({ status: 204 }));
    await page.route('https://cdn.test/**', route => route.fulfill({ status: 204 }));
    const content = '@№9：你抢到了来自№8楼的328个奥利奥！\n——' +
        '[b]恭喜[/b][spoiler=奖励][color=#123456]好运[/color][/spoiler]<i>原文</i>' +
        `[img]${image}[/img][emoji]https://cdn.test/b.png[/emoji][customemoji]https://cdn.test/c.gif[/customemoji]`;
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content, created_by_admin: 2 },
    ]);
    const result = page.locator('#f_1 .post-span');
    await expect(result.locator('b')).toHaveText('恭喜');
    await result.locator('summary').click();
    await expect(result.getByText('好运', { exact: true })).toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(result).toContainText('<i>原文</i>');
    await expect(result.locator('img').first()).toHaveAttribute('src', image);
    await expect(result.locator('.emoji-img')).toHaveAttribute('src', 'https://cdn.test/b.png');
    await expect(result.locator('.custom-emoji-img')).toHaveAttribute('src', 'https://cdn.test/c.gif');
    await page.evaluate(() => {
        localStorage.setItem('no_image_mode', 'true');
        localStorage.setItem('no_emoji_mode', 'true');
    });
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(result.locator('.img-svg')).toHaveAttribute('origin-src', image);
    await expect(result.locator('.emoji-img')).toHaveCount(0);
    await expect(result.locator('.custom-emoji-img')).toHaveCount(1);
    await page.evaluate(() => {
        localStorage.setItem('no_custom_emoji_mode', 'true');
        localStorage.setItem('no_emoji_mode', 'false');
    });
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(result.locator('.emoji-img')).toHaveCount(1);
    await expect(result.locator('.custom-emoji-img')).toHaveCount(0);
});

test('battle messages render literal custom text and keep amount highlighting', async ({ page }) => {
    await page.route('**/api/battles/42?**', route => route.fulfill({ json: { code: 200, data: {
        battle: { id: 42, chara_group: 0, progress: 2 },
        battle_messages: [
            { message_type: 1, message: '<b>玩家</b> 10,000', chara_url: '/favicon.ico' },
            { message_type: 2, message: '<img src=x>台词', chara_url: '/favicon.ico' },
        ],
    } } }));
    await openThread(page, [
        { content_version: 0, content: '首楼' },
        { content_version: 2, content: '大乱斗', battle_id: 42 },
    ]);
    await expect(page.locator('.battle-card .big-number-2')).toHaveText('10,000');
    await expect(page.locator('.battle-card')).toContainText('<img src=x>台词');
    await expect(page.locator('.battle-card b,.battle-card img[src=x]')).toHaveCount(0);
});

test('BBCode toolbar wraps a selection, inserts at the caret and works on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 740 });
    await openThread(page, [{ content_version: 0, content: '楼主' }]);
    const bar = page.getByRole('group', { name: 'BBCode 编辑栏' });
    const button = (name: string) => bar.getByRole('button', { name, exact: true });
    const primary = ['B', 'I', '大', '色', '黑', '图', '折'];
    await expect(bar).toBeVisible();
    expect(await bar.getByRole('button').evaluateAll(buttons => new Set(buttons.map(b => b.getBoundingClientRect().top)).size)).toBe(1);
    await expect(bar.getByRole('button')).toHaveText([...primary, '更多']);
    await button('更多').click();
    await expect(bar.getByRole('button')).toHaveText([...primary, 'U', 'S', '链接', '对齐', '音频', '视频', '收回']);
    await button('收回').click();
    await expect(bar.getByRole('button')).toHaveText([...primary, '更多']);
    for (const name of ['发红包', '大乱斗', 'Roll点', '涂鸦板', '屏蔽词']) {
        await expect(page.getByRole('button', { name, exact: true })).toBeVisible();
    }
    await expect(page.getByRole('button', { name: '快捷代码' })).toHaveCount(0);
    expect(await bar.evaluate(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth)).toBe(true);
    const input = page.getByPlaceholder('正文内容');
    await input.fill('前中后');
    await input.press('ArrowLeft');
    await input.press('Shift+ArrowLeft');
    await button('B').click();
    await expect(input).toHaveValue('前[b]中[/b]后');
    await page.getByRole('button', { name: '撤回', exact: true }).click();
    await expect(input).toHaveValue('前中后');
    await input.selectText();
    await button('大').click();
    await expect(input).toHaveValue('[size=24]前中后[/size]');
    await input.fill('');
    await button('大').click();
    await page.keyboard.insertText('标题');
    await expect(input).toHaveValue('[size=24]标题[/size]');
    await input.fill('');
    await button('图').click();
    await page.keyboard.insertText('/favicon.ico');
    await expect(input).toHaveValue('[img]/favicon.ico[/img]');
    await page.getByRole('button', { name: '清空', exact: true }).click();
    await page.getByRole('button', { name: '确定', exact: true }).click();
    await expect(input).toHaveValue('');
});

test('BBCode saves only confirmed custom colors and keeps the last four across accounts', async ({ page }) => {
    await openThread(page, [{ content_version: 0, content: '楼主' }]);
    const open = page.getByRole('button', { name: '色', exact: true });
    const hex = page.locator('.n-color-picker-input input');
    const swatches = page.locator('.n-color-picker-swatch');
    const confirm = page.getByRole('button', { name: '确认', exact: true });
    await open.click();
    await hex.fill('#123456');
    await page.getByPlaceholder('正文内容').click();
    await open.click();
    await expect(swatches).toHaveCount(4);
    await swatches.first().click();
    await confirm.click();

    const colors = ['#AABBCC', '#223344', '#334455', '#445566'];
    for (const value of [...colors, '#aabbcc', '#556677']) {
        await open.click();
        await hex.fill(value);
        await confirm.click();
        await expect(page.locator('#content-input')).toHaveValue(new RegExp('\\[color=' + value + '\\]', 'i'));
    }
    const saved = await page.evaluate(() => JSON.parse(localStorage.getItem('bbcode_recent_colors')!));
    expect(saved).toHaveLength(4);
    await page.evaluate(colors => localStorage.setItem('bbcode_recent_colors', JSON.stringify(['#112233', ...colors])), saved);
    await page.addInitScript(() => localStorage.setItem('Binggan', 'another_binggan'));
    await page.reload({ waitUntil: 'domcontentloaded' });
    await open.click();
    await expect(swatches).toHaveCount(8);
    expect(await swatches.evaluateAll(items => new Set(items.map(item => item.getBoundingClientRect().top)).size)).toBe(1);
    expect(await page.evaluate(() => localStorage.getItem('Binggan'))).toBe('another_binggan');
    const expected = ['#4B9E5F', '#BF3F53', '#E4A341', '#5896F5', '#334455', '#445566', '#AABBCC', '#556677'];
    for (const [index, value] of expected.entries()) {
        await swatches.nth(index).click();
        await expect(hex).toHaveValue(value);
    }
});

test('BBCode color, link and alignment dialogs preserve selected text', async ({ page }) => {
    await openThread(page, [{ content_version: 0, content: '楼主' }]);
    const input = page.getByPlaceholder('正文内容');
    const button = (name: string) => page.getByRole('button', { name, exact: true });
    await input.fill('测试');
    await input.selectText();
    await button('色').click();
    await expect(page.locator('.n-color-picker-swatch')).toHaveCount(4);
    await page.locator('.n-color-picker-swatch').nth(1).click();
    await button('确认').click();
    await expect(input).toHaveValue('[color=#BF3F53]测试[/color]');
    await input.selectText();
    await button('更多').click();
    await button('对齐').click();
    await page.getByText('居右', { exact: true }).click();
    await button('插入').click();
    await expect(input).toHaveValue('[align=right][color=#BF3F53]测试[/color][/align]');
    await input.fill('查看');
    await input.selectText();
    await button('链接').click();
    await expect(page.getByPlaceholder('显示文字')).toHaveValue('查看');
    await page.getByPlaceholder('链接网址').fill('https://example.org');
    await button('插入').click();
    await expect(input).toHaveValue('[url=https://example.org]查看[/url]');
    await input.fill('');
    await button('对齐').click();
    await button('插入').click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(input).toBeFocused();
    await page.keyboard.insertText('居中内容');
    await expect(input).toHaveValue('[align=center]居中内容[/align]');
});

test('audio wraps an HTTPS URL, previews and plays on demand', async ({ page }) => {
    const url = 'https://media.test/sss.mp3?track=1&v=2';
    const source = '[audio]' + url + '[/audio]';
    let requests = 0;
    await page.route('https://media.test/**', route => {
        requests++;
        // Silent MPEG-1 Layer III frames, 128 kbps at 44.1 kHz.
        const frame = Buffer.alloc(417);
        frame.writeUInt32BE(0xfffb9000);
        return route.fulfill({ contentType: 'audio/mpeg', body: Buffer.concat(Array(40).fill(frame)) });
    });
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content: source },
        { content_version: 2, content: '[audio]javascript:alert(1)[/audio][audio]http://media.test/a.mp3[/audio]' },
    ]);
    const player = page.locator('#f_1 audio');
    await expect(player).toHaveAttribute('src', url);
    await expect(player).toHaveAttribute('controls', '');
    await expect(player).toHaveAttribute('preload', 'none');
    await expect(page.locator('#f_2 audio')).toHaveCount(0);
    const input = page.getByPlaceholder('正文内容');
    await input.fill(url);
    await input.selectText();
    const bar = page.getByRole('group', { name: 'BBCode 编辑栏' });
    await bar.getByRole('button', { name: '更多' }).click();
    await bar.getByRole('button', { name: '音频' }).click();
    await expect(input).toHaveValue(source);
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    await expect(page.locator('.post-span audio')).toHaveCount(2);
    expect(requests).toBe(0);
    await player.evaluate((audio: HTMLAudioElement) => audio.play());
    await expect.poll(() => player.evaluate((audio: HTMLAudioElement) => audio.currentTime)).toBeGreaterThan(0);
});

test('video wraps an HTTPS link and fits narrow replies and previews', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 740 });
    const url = 'https://samplelib.com/mp4/sample-5s-720p.mp4';
    const source = '[video]' + url + '[/video]';
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content: source },
        { content_version: 2, content: '[video]javascript:alert(1)[/video][video]http://media.test/a.mp4[/video]' },
    ]);
    const player = page.locator('#f_1 video');
    await expect(player).toHaveAttribute('src', url);
    await expect(player).toHaveAttribute('controls', '');
    await expect(player).toHaveJSProperty('playsInline', true);
    await expect(player).toHaveAttribute('preload', 'none');
    await expect(page.locator('#f_2 video')).toHaveCount(0);
    expect(await player.evaluate(el => el.getBoundingClientRect().right <= innerWidth)).toBe(true);
    const input = page.getByPlaceholder('正文内容');
    await input.fill(url);
    await input.selectText();
    const bar = page.getByRole('group', { name: 'BBCode 编辑栏' });
    await bar.getByRole('button', { name: '更多' }).click();
    await bar.getByRole('button', { name: '视频' }).click();
    await expect(input).toHaveValue(source);
    await page.getByRole('button', { name: '功能', exact: true }).click();
    await page.getByText('实时预览', { exact: true }).click();
    await expect(page.locator('.post-span video')).toHaveCount(2);
});

test('media folding applies to audio and video players but not code examples', async ({ page }) => {
    await page.addInitScript(() => {
        localStorage.setItem('no_video_mode', 'true');
        new MutationObserver(records => {
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (node instanceof Element && (node.matches('audio,video') || node.querySelector('audio,video'))) {
                        document.documentElement.dataset.mediaMounted = 'true';
                    }
                }
            }
        }).observe(document, { childList: true, subtree: true });
    });
    const source = '[audio]https://media.test/sss.mp3[/audio]';
    await openThread(page, [
        { content_version: 3, content: '<div><VIDEO src="https://media.test/movie.mp4"></VIDEO></div>' },
        { content_version: 2, content: source },
        { content_version: 2, content: '[code]' + source + '[/code]' },
        { content_version: 2, content: '[video]https://media.test/movie.webm[/video]' },
    ]);
    await expect(page.locator('#f_2 code')).toHaveText(source);
    await expect(page.getByText('音视频折叠（点击展开）')).toHaveCount(3);
    await expect(page.locator('html')).not.toHaveAttribute('data-media-mounted', 'true');
    await page.locator('#f_0').getByText('音视频折叠（点击展开）').click();
    await expect(page.locator('#f_0 video')).toBeVisible();
    await page.locator('#f_1').getByText('音视频折叠（点击展开）').click();
    await expect(page.locator('#f_1 audio')).toBeVisible();
    await page.locator('#f_3').getByText('音视频折叠（点击展开）').click();
    await expect(page.locator('#f_3 video')).toHaveAttribute('src', 'https://media.test/movie.webm');
});

test('mixed posts fold nested BBCode audio and ignore literal or removed media', async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('no_video_mode', 'true'));
    const audio = '[audio]https://media.test/sss.mp3[/audio]';
    await openThread(page, [
        { content_version: 3, content: '<section><div>[b]' + audio + '[/b]</div></section>' },
    ]);
    await page.locator('#f_0').getByText('音视频折叠（点击展开）').click();
    await expect(page.locator('#f_0 audio')).toBeVisible();
    await openThread(page, [
        { content_version: 3, content: '<!-- <video> --><iframe></iframe><code>' + audio + '</code>' },
        { content_version: 2, content: '[audio]javascript:alert(1)[/audio]' },
    ]);
    await expect(page.locator('#f_0 code')).toHaveText(audio);
    await expect(page.locator('#f_1 .post-span')).toContainText('javascript:alert(1)');
    await expect(page.getByText('音视频折叠（点击展开）')).toHaveCount(0);
});

test('blackout toggles opacity without native inert support', async ({ page }) => {
    await page.addInitScript(() => Reflect.deleteProperty(HTMLElement.prototype, 'inert'));
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content: '[blackout]答案[/blackout]' },
    ]);
    const mask = page.locator('#f_1 .blackout');
    const text = mask.locator(':scope > span');
    await expect(text).toHaveCSS('opacity', '0');
    await mask.click();
    await expect(mask).toHaveAttribute('aria-expanded', 'true');
    await expect(text).toHaveCSS('opacity', '1');
    await expect(text).not.toHaveAttribute('inert');
    await mask.click();
    await expect(text).toHaveCSS('opacity', '0');
});

test('blackout hides formatted text until revealed in replies and preview', async ({ page }) => {
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content: '[blackout][b]答案[/b][/blackout]' },
    ]);
    const post = page.locator('#f_1');
    await expect(post.locator('[inert]')).toHaveCSS('opacity', '0');
    await post.getByRole('button', { name: '显示涂黑内容' }).click();
    await expect(post.locator('b')).toHaveText('答案');
    await expect(post.locator('[inert]')).toHaveCount(0);
    await post.getByRole('button', { name: '重新涂黑内容' }).click();
    await expect(post.locator('[inert]')).toHaveCSS('opacity', '0');
    await post.getByRole('button', { name: '显示涂黑内容' }).click();
    const input = page.getByPlaceholder('正文内容');
    await input.fill('谜底');
    await input.selectText();
    await page.getByRole('button', { name: '黑', exact: true }).click();
    await expect(input).toHaveValue('[blackout]谜底[/blackout]');
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    const mask = page.getByRole('button', { name: '显示涂黑内容' });
    await mask.press('Enter');
    await expect(mask).toHaveCount(0);
    await expect(page.getByText('谜底', { exact: true })).toBeVisible();
});

test('quotes preserve clickable blackouts independently of the original reveal state', async ({ page }) => {
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content: '前[blackout][b]答案[/b][/blackout]中[blackout]谜底[/blackout]后' },
    ]);
    const post = page.locator('#f_1');
    await post.getByRole('button', { name: '显示涂黑内容' }).first().click();
    await post.getByText('№1', { exact: true }).click();
    await expect(page.locator('#content-input')).toHaveValue(/^\[quote\]前\[blackout\]答案\[\/blackout\]中\[blackout\]谜底\[\/blackout\]后\n@№1/);
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    const quote = page.locator('.quote-content');
    await expect(quote.locator('[inert]')).toHaveCount(2);
    await quote.getByRole('button', { name: '显示涂黑内容' }).first().click();
    await expect(quote.locator('[inert]')).toHaveText('谜底');
    await quote.getByRole('button', { name: '重新涂黑内容' }).press('Space');
    await expect(quote.locator('[inert]')).toHaveCount(2);
    await expect(post.locator('[inert]')).toHaveCount(1);
});

test('trimming older quotes keeps nested blackout boundaries balanced', async ({ page }) => {
    await openThread(page, [
        { content_version: 0, content: '楼主' },
        { content_version: 2, content: '[blackout]旧@№1\n保留[blackout]答案[/blackout][/blackout]\n@№2\n@№3' },
    ]);
    await page.locator('#f_1').getByText('№1', { exact: true }).click();
    await expect(page.locator('#content-input')).toHaveValue(/^\[quote\]\[blackout\]保留\[blackout\]答案\[\/blackout\]\[\/blackout\]/);
});

test('mixed first posts parse only sanitized text and retain BBCode tools on edit', async ({ page }) => {
    const content = `<style>
    .title {
        color: #123456;
    }
    .post-created-at::after { content: "时间后缀"; }
    .post-theme-button::after { content: "主题页"; }
</style><div class="title" title="[b]标题[/b]" onclick="bad()">` +
        '[b]混排[/b][blackout]答案[/blackout]<code>[b]原文[/b]</code></div>';
    await openThread(page, [
        { content_version: 3, content },
        { content_version: 3, content: '<b>错误楼层</b>' },
    ]);
    const first = page.locator('#f_0 .post-span');
    await expect(first.locator('b')).toHaveText('混排');
    await expect(first.locator('b')).toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(first.locator('code')).toHaveText('[b]原文[/b]');
    await expect(first.locator('div')).toHaveAttribute('title', '[b]标题[/b]');
    await expect(first.locator('[onclick]')).toHaveCount(0);
    await first.getByRole('button', { name: '显示涂黑内容' }).click();
    await expect(first).toContainText('答案');
    await expect(page.locator('#f_1 .post-span')).toHaveText('<b>错误楼层</b>');
    await page.route('**/first-post/edit', route => route.fulfill({ json: { code: 200, data: {
        ...context, first_post: { ...context.first_post, content_version: 3, content },
    } } }));
    await page.getByRole('link', { name: '修改', exact: true }).click();
    await expect(page.getByPlaceholder('正文内容')).toHaveValue(content);
    await expect(page.getByRole('group', { name: 'BBCode 编辑栏' })).toBeVisible();
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    await expect(page.locator('.first-post-preview b')).toHaveText('混排');
    await expect(page.locator('.first-post-preview b')).toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(page.locator('.first-post-preview .post-created-at')).toHaveCSS('content', '"时间后缀"', { pseudo: 'after' });
    await expect(page.locator('.post-theme-button').filter({ hasText: '提交' })).toHaveCSS('content', 'none', { pseudo: 'after' });
    await page.route('**/first-post/history**', route => route.fulfill({ json: { code: 200, data: {
        ...context, first_post: { ...context.first_post, content_version: 3 },
        pagination: { currentPage: 1, lastPage: 1, total: 1 },
        versions: [{ version: 0, content, version_at: context.thread_data.created_at, is_current: true }],
    } } }));
    await page.goto('/edit-thread-history/10001');
    await expect(page.locator('#revision-0 b')).toHaveText('混排');
    await expect(page.locator('#revision-0 b')).not.toHaveCSS('color', 'rgb(18, 52, 86)');
});

test('mixed first posts can replace numbered avatars only with a single HTTPS image', async ({ page }) => {
    const requests: string[] = [];
    await page.route('https://decor.test/**', route => {
        requests.push(route.request().url());
        return route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32"/>' });
    });
    const content = `<style>
    img.head_1 {
        content: url(https://decor.test/avatar.png);
    }

    img.head_1 { content: url(http://decor.test/insecure); }
    img.head_1 { content: none; }
    img.head_1 { content: url(https://decor.test/one) url(https://decor.test/two); }
    img, button { content: url(https://decor.test/other); }
</style>头像测试
第二行`;
    await openThread(page, [
        { content_version: 3, content },
        { content_version: 2, content: '回复' },
        { content_version: 2, content: '其他头像', random_head: 2 },
    ]);
    expect(await page.locator('#f_0 .post-span').innerText()).toBe('头像测试\n第二行');
    const head = page.locator('#f_1 .random-head-container img');
    await expect(head).toHaveCSS('content', 'url("https://decor.test/avatar.png")');
    await expect(page.locator('#f_2 .random-head-container img')).toHaveCSS('content', 'normal');
    await expect(page.getByRole('button', { name: '色', exact: true })).toHaveCSS('content', 'normal');
    await expect.poll(() => requests).toEqual(['https://decor.test/avatar.png']);
    for (const key of ['no_image_mode', 'no_decoration', 'no_head_mode']) {
        await page.evaluate(setting => {
            for (const name of ['no_image_mode', 'no_decoration', 'no_head_mode']) localStorage.setItem(name, String(name === setting));
        }, key);
        requests.length = 0;
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(page.locator('#f_1 .post-span')).toHaveText('回复');
        if (key === 'no_head_mode') await expect(head).toHaveCount(0);
        else await expect(head).toHaveCSS('content', 'normal');
        expect(requests).toEqual([]);
    }
});

test('decorations can add colored text to timestamps, nicknames, controls and custom classes', async ({ page }) => {
    const content = `<style>
        span.post-created-at:after { content:" 小尾巴 "; color:#bba1cb; position:fixed; }
        .post-nick-name::before { content:"前缀"; }
        .bbcode-toolbar:before { content:"编辑"; }
        .post-theme-button::after, .badge::after { content:"！"; }
    </style><span class="badge">测试</span>`;
    await openThread(page, [{ content_version: 3, content }, { content_version: 2, content: '回复' }]);
    const timestamp = page.locator('#f_1 .post-created-at');
    await expect(timestamp).toHaveCSS('content', '" 小尾巴 "', { pseudo: 'after' });
    await expect(timestamp).toHaveCSS('color', 'rgb(187, 161, 203)', { pseudo: 'after' });
    await expect(timestamp).toHaveCSS('position', 'static', { pseudo: 'after' });
    await expect(page.locator('#f_1 .post-nick-name')).toHaveCSS('content', '"前缀"', { pseudo: 'before' });
    await expect(page.locator('.bbcode-toolbar')).toHaveCSS('content', '"编辑"', { pseudo: 'before' });
    await expect(page.locator('.post-theme-button').filter({ hasText: '提交' })).toHaveCSS('content', '"！"', { pseudo: 'after' });
    await expect(page.locator('.decoration-badge')).toHaveCSS('content', '"！"', { pseudo: 'after' });
    await page.locator('#f_1 .post-nick-name').click();
    await expect(page.locator('#content-input')).toHaveValue(/^\[quote\]回复\n@№1[^]*\[\/quote\]\n$/);
    await expect(page.locator('#content-input')).not.toHaveValue(/小尾巴|前缀/);
    await page.getByRole('button', { name: '展开侧栏' }).click();
    await page.getByRole('button', { name: '屏蔽', exact: true }).hover();
    await page.getByText('关闭装修', { exact: true }).click();
    await expect(timestamp).toHaveCSS('content', 'none', { pseudo: 'after' });
});

test('pseudo-elements accept only short literal text on specific targets', async ({ page }) => {
    const limit = '🌟'.repeat(50);
    const content = `<style>
        .post-created-at::before { content:"${limit}"; }
        .post-created-at::before { content:"${limit}X"; }
        .post-created-at::before { content:"换行\\A "; }
        .post-created-at::before { content:"方向\\202e "; }
        .post-created-at::before { content:"甲" "乙"; }
        .post-created-at::before { content:attr(class); }
        .post-created-at::before { content:url(https://decor.test/no); }
        .post-created-at::before { content:var(--x, "替换"); }
        span::before, *::before { content:"全局"; }
        .post-created-at::after { content:"测试"; background-color:red; color:var(--x, red); }
    </style>正文`;
    await openThread(page, [{ content_version: 3, content }]);
    const timestamp = page.locator('#f_0 .post-created-at');
    await expect(timestamp).toHaveCSS('content', '"' + limit + '"', { pseudo: 'before' });
    await expect(timestamp).toHaveCSS('content', '"测试"', { pseudo: 'after' });
    await expect(timestamp).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)', { pseudo: 'after' });
    await expect(timestamp).not.toHaveCSS('color', 'rgb(255, 0, 0)', { pseudo: 'after' });
    await expect(page.locator('#f_0 .post-nick-name')).toHaveCSS('content', 'none', { pseudo: 'before' });
});

test('page decoration supports static selectors, sidebar replacement and a persistent off switch', async ({ page }) => {
    await page.route('https://decor.test/icon', route => route.fulfill({
        contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"><circle r="8"/></svg>',
    }));
    const content = '<style>.sidebar-button{background-image:url(https://decor.test/icon)}' +
        '.post-item .post-footer-text{color:#123456;display:none;position:fixed;margin:100px}' +
        '.bbcode-toolbar > button{border-radius:13px} .sidebar:has(button){display:none}' +
        '.sidebar-button:hover{background-image:url(https://decor.test/hover)}</style>' +
        '<b style="color:#123456">首楼</b>[b]混排[/b]';
    await openThread(page, [
        { content_version: 3, content },
        { content_version: 0, content: '<style>body{background-color:#234567}</style>历史回复' },
    ]);
    const icon = page.locator('.sidebar-button .n-icon');
    const footer = page.locator('#f_1 .post-footer-text');
    await expect(icon).toHaveCSS('visibility', 'hidden');
    await expect(footer).toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(footer).toBeVisible();
    await expect(footer).not.toHaveCSS('position', 'fixed');
    await expect(footer).not.toHaveCSS('margin-top', '100px');
    await expect(page.getByRole('button', { name: 'B', exact: true })).toHaveCSS('border-radius', '13px');
    await page.getByRole('button', { name: '展开侧栏' }).click();
    await expect(page.getByRole('button', { name: '收起侧栏' })).toBeVisible();
    await page.getByRole('button', { name: '屏蔽', exact: true }).hover();
    await page.getByText('关闭装修', { exact: true }).click();
    await expect(icon).toBeVisible();
    await expect(footer).not.toHaveCSS('color', 'rgb(18, 52, 86)');
    await expect(page.locator('body')).not.toHaveCSS('background-color', 'rgb(35, 69, 103)');
    await expect(page.locator('#f_0 b')).toHaveText(['首楼', '混排']);
    await page.reload();
    await expect(page.locator('#f_0 b')).toHaveCount(2);
    await expect(page.locator('.sidebar-button')).toHaveCSS('background-image', 'none');
    await page.getByRole('button', { name: '屏蔽', exact: true }).hover();
    await page.getByText('关闭装修', { exact: true }).click();
    await expect(icon).toHaveCSS('visibility', 'hidden');
    await page.getByText('图片', { exact: true }).click();
    await expect(icon).toBeVisible();
    await expect(page.locator('.sidebar-button')).toHaveCSS('background-image', 'none');
});

test('failed sidebar image keeps the original icon', async ({ page }) => {
    await page.route('https://decor.test/broken', route => route.abort());
    await openThread(page, [{
        content_version: 3, content: '<style>.sidebar-button{background-image:url(https://decor.test/broken)}</style>首楼',
    }]);
    await expect(page.locator('.sidebar-button')).toHaveCSS('background-image', 'url("https://decor.test/broken")');
    await expect(page.locator('.sidebar-button .n-icon')).toBeVisible();
});

test('BBCode-only first posts stay literal in the thread, editor and history', async ({ page }) => {
    const content = '<b>HTML</b>[b]文字[/b]';
    await openThread(page, [{ content_version: 2, content }]);
    const first = page.locator('#f_0 .post-span');
    await expect(first).toHaveText('<b>HTML</b>文字');
    const data = { ...context, first_post: { ...context.first_post, content_version: 2, content } };
    await page.route('**/first-post/edit', route => route.fulfill({ json: { code: 200, data } }));
    await page.getByRole('link', { name: '修改', exact: true }).click();
    await expect(page.getByPlaceholder('正文内容')).toHaveValue(content);
    await expect(page.getByText('我要装修', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: '功能', exact: true }).hover();
    await page.getByText('实时预览', { exact: true }).click();
    await expect(page.locator('.first-post-preview .post-span')).toHaveText('<b>HTML</b>文字');
    await page.route('**/first-post/history**', route => route.fulfill({ json: { code: 200, data: {
        ...data, pagination: { currentPage: 1, lastPage: 1, total: 1 },
        versions: [{ version: 0, content, version_at: context.thread_data.created_at, is_current: true }],
    } } }));
    await page.goto('/edit-thread-history/10001');
    await expect(page.locator('#revision-0 .post-span')).toHaveText('<b>HTML</b>文字');
});
