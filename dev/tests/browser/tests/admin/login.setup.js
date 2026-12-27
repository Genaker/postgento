import { test, expect, open } from '../shop.js';

const user = process.env.ADMIN_USER || 'admin';
const password = process.env.ADMIN_PASSWORD || 'Test12345x';

test('an administrator logs in, but not with a wrong password', async ({ page, browser, baseURL }, info) => {
  const login = async (page, word) => {
    await page.locator('#username').fill(user);
    await page.locator('#login').fill(word);
    await page.getByRole('button', { name: 'Sign in' }).click();
  };
  await open(page, '/admin/');
  await login(page, `${password}-wrong`);
  await expect(page.locator('.message-error')).toContainText('incorrect');
  await login(page, password);
  await expect(page.locator('.page-title')).toHaveText('Dashboard');
  await page.context().storageState({ path: '.auth/admin-0.json' });

  // One session for each worker
  for (let i = 1; i < info.config.workers; i++) {
    const context = await browser.newContext({ baseURL });
    const other = await context.newPage();
    await open(other, '/admin/');
    await login(other, password);
    await expect(other.locator('.page-title')).toHaveText('Dashboard');
    await context.storageState({ path: `.auth/admin-${i}.json` });
    await context.close();
  }
});
