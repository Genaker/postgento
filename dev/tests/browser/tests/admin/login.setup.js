import { test, expect, open } from '../shop.js';

const user = process.env.ADMIN_USER || 'admin';
const password = process.env.ADMIN_PASSWORD || 'Test12345x';

test('an administrator logs in, but not with a wrong password', async ({ page }) => {
  const login = async (word) => {
    await page.locator('#username').fill(user);
    await page.locator('#login').fill(word);
    await page.getByRole('button', { name: 'Sign in' }).click();
  };
  await open(page, '/admin/');
  await login(`${password}-wrong`);
  await expect(page.locator('.message-error')).toContainText('incorrect');
  await login(password);
  await expect(page.locator('.page-title')).toHaveText('Dashboard');
  await page.context().storageState({ path: '.auth/admin.json' });
});
