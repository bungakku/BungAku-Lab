// BungAku-DXC in wp-admin: the meta box, a real .docx conversion in the plugin's own engine, and "Insert into editor" in both editors.
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const { test, expect } = require('@playwright/test');
const { BASE, ROOT, adminUrl, watchErrors } = require('../../../tests/browser/lib');

const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'lab-dxc-'));
const make = (name, ...args) => {
  const f = path.join(dir, name);
  execFileSync('php', [path.join(ROOT, 'targets', 'bungaku-dxc', 'fixtures', 'make-docx.php'), f, ...args]);
  return f;
};
const sample = make('sample.docx');
const notDocx = make('not-a-document.docx', 'plain');

const open = async (page, to) => {
  await page.goto(adminUrl(to), { waitUntil: 'load' });
  // The block editor greets a new user with a modal that covers the page; switch the guide off in whichever store this WordPress has.
  await page.evaluate(() => {
    try {
      const d = window.wp && window.wp.data;
      if (!d) return;
      if (d.dispatch('core/preferences')) d.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    } catch (e) { /* older WordPress */ }
    try { if (window.wp.data.select('core/edit-post').isFeatureActive('welcomeGuide')) window.wp.data.dispatch('core/edit-post').toggleFeature('welcomeGuide'); } catch (e) { /* newer WordPress */ }
  });
  await page.keyboard.press('Escape');
};
// Since WordPress 6 the block editor keeps its legacy meta boxes behind a collapsed "Meta Boxes" bar at the bottom; older versions show them.
const reveal = async (page) => {
  const uploader = page.locator('#bungaku-dxc-uploader');
  await expect(page.locator('#bungaku_dxc')).toBeAttached({ timeout: 30_000 });
  if (!(await uploader.isVisible())) {
    const bar = page.getByRole('button', { name: 'Meta Boxes' });
    if (await bar.count()) await bar.first().press('Enter'); // a "Drag to resize" separator sits over the middle of the bar, so click-by-center is intercepted
  }
  await expect(uploader).toBeVisible({ timeout: 15_000 });
};
const convert = async (page, file) => {
  await page.locator('#bungaku-dxc-upload').setInputFiles(file);
  await expect(page.locator('#bungaku-dxc-uploader')).toHaveClass(/status-loaded/, { timeout: 30_000 });
};

test.describe('meta box', () => {
  for (const type of ['post', 'page']) {
    test(`is on the ${type} editor with its uploader`, async ({ page }) => {
      await open(page, `/wp-admin/post-new.php?post_type=${type}`);
      await reveal(page);
      await expect(page.locator('#bungaku-dxc-upload')).toHaveAttribute('accept', '.docx');
      await expect(page.locator('#bungaku-dxc-uploader')).toHaveClass(/status-empty/);
    });
  }

  test('assets are not loaded outside the editing screens', async ({ page }) => {
    await page.goto(adminUrl('/wp-admin/index.php'), { waitUntil: 'load' });
    expect(await page.locator('link[id^="bungaku-dxc"], script[id^="bungaku-dxc"]').count()).toBe(0);
  });

  test('axe on the meta box (advisory: reports, does not fail)', async ({ page }, info) => {
    await open(page, '/wp-admin/post-new.php?post_type=page');
    await reveal(page);
    await page.addScriptTag({ content: fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8') });
    const v = await page.evaluate(async () => (await window.axe.run('#bungaku_dxc')).violations.map((x) => `${x.id} (${x.impact}) x${x.nodes.length}`));
    for (const x of v) info.annotations.push({ type: 'advisory', description: x });
  });
});

test.describe('conversion', () => {
  test('a .docx becomes semantic HTML in the Raw HTML and Visual tabs', async ({ page }) => {
    const errors = watchErrors(page);
    await open(page, '/wp-admin/post-new.php?post_type=page');
    await reveal(page);
    await convert(page, sample);
    const raw = await page.locator('#bungaku-dxc-raw-preview').textContent();
    for (const re of [
      /<h1>Lab Sample Heading<\/h1>/,
      /<h2>Second heading<\/h2>/,
      /<strong>bold<\/strong>/,
      /<em>italic<\/em>/,
      /<ul>[\s\S]*Bullet one[\s\S]*<ul>[\s\S]*Bullet nested[\s\S]*<\/ul>[\s\S]*Bullet two[\s\S]*<\/ul>/,
      /<ol>[\s\S]*Step one[\s\S]*Step two[\s\S]*<\/ol>/,
      /<table>[\s\S]*<thead>[\s\S]*Head A[\s\S]*<tbody>[\s\S]*Cell B1[\s\S]*<\/table>/,
      /<blockquote>[\s\S]*A quoted line[\s\S]*<\/blockquote>/,
    ]) {
      expect(raw, `raw HTML matches ${re}`).toMatch(re);
    }
    const visual = page.frameLocator('#bungaku-dxc-visual-preview');
    await expect(visual.locator('h1')).toHaveText('Lab Sample Heading');
    await expect(visual.locator('table tr')).toHaveCount(2);
    expect(errors, 'no script errors or failed requests while converting').toEqual([]);
  });

  test('a file that is not a Word document shows the error, not a broken page', async ({ page }) => {
    await open(page, '/wp-admin/post-new.php?post_type=page');
    await reveal(page);
    await page.locator('#bungaku-dxc-upload').setInputFiles(notDocx);
    await expect(page.locator('#bungaku-dxc-uploader')).toHaveClass(/status-error/, { timeout: 30_000 });
    await expect(page.locator('#bungaku-dxc-error-message')).not.toBeEmpty();
    await expect(page.locator('#bungaku-dxc-insert')).toBeHidden();
  });
});

test.describe('insert into the editor', () => {
  test('block editor: one Classic block with the converted HTML', async ({ page }) => {
    await open(page, '/wp-admin/post-new.php?post_type=page');
    await reveal(page);
    await convert(page, sample);
    await page.locator('#bungaku-dxc-insert').click();
    await expect.poll(
      () => page.evaluate(() => {
        const s = window.wp.data.select('core/block-editor') || window.wp.data.select('core/editor');
        return s.getBlocks().filter((b) => b.name === 'core/freeform' && /<h1>Lab Sample Heading<\/h1>/.test(b.attributes.content)).length;
      }),
      { timeout: 15_000 },
    ).toBe(1);
  });

  test('classic editor: the HTML lands in TinyMCE and in the text area', async ({ page, context }) => {
    await context.addCookies([{ name: 'lab_classic', value: '1', url: BASE }]);
    await open(page, '/wp-admin/post-new.php?post_type=page');
    await expect(page.locator('body.block-editor-page')).toHaveCount(0);
    await page.waitForFunction(() => window.tinyMCE && tinyMCE.get('content') && !tinyMCE.get('content').isHidden(), null, { timeout: 30_000 });
    await convert(page, sample);
    await page.locator('#bungaku-dxc-insert').click();
    await expect.poll(() => page.evaluate(() => tinyMCE.get('content').getContent()), { timeout: 15_000 }).toMatch(/<h1>Lab Sample Heading<\/h1>/);
    expect(await page.evaluate(() => tinyMCE.get('content').getContent())).toMatch(/<table>/);
  });
});
