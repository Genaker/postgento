import { test, expect, open, ready } from '../shop.js';

test('the home page and a page that does not exist', async ({ page }) => {
  await open(page, '/');
  await expect(page.locator('.page-footer')).toBeVisible();
  await expect(page.locator('.minicart-wrapper')).toBeVisible();

  const missing = await page.goto('/no-such-page');
  expect(missing.status()).toBe(404);
  await expect(page.locator('.page-title')).toContainText('Whoops, our bad...');
});

test('a guest compares two products and removes one', async ({ page }) => {
  for (const [path, name] of [['/cotton-shirt.html', 'Cotton Shirt'], ['/silk-scarf.html', 'Silk Scarf']]) {
    await open(page, path);
    await page.locator('.product-addto-links .tocompare').click();
    await expect(page.locator('.message-success')).toContainText(`You added product ${name} to the comparison list.`);
  }

  await open(page, '/catalog/product_compare/');
  const table = page.locator('#product-comparison');
  await expect(table.locator('.product-item-name')).toHaveCount(2);
  await expect(table).toContainText('Cotton Shirt');
  await expect(table).toContainText('Silk Scarf');
  await expect(table).toContainText('$30.00');

  await table.locator('.action.delete').first().click();
  await page.locator('.modal-popup.confirm .action-accept').click();
  await expect(page.locator('.message-success')).toContainText('from the comparison list.');
  await expect(table.locator('.product-item-name')).toHaveCount(1);
});

test('a guest writes a review of a product', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await page.locator('#tab-label-reviews-title').click();
  const form = page.locator('#review-form');
  await form.locator('#nickname_field').fill('Ada');
  await form.locator('#summary_field').fill('Fits well');
  await form.locator('#review_field').fill('Soft cotton, and the size is right.');
  await ready(page);
  await form.getByRole('button', { name: 'Submit Review' }).click();
  await expect(page.locator('.message-success')).toContainText('You submitted your review for moderation.');
});

test('a visitor subscribes to the newsletter, but only once', async ({ page }) => {
  const email = `news.${Date.now()}@example.com`;
  const subscribe = async (address) => {
    await open(page, '/');
    await page.locator('#newsletter').fill(address);
    await page.locator('.block.newsletter').getByRole('button', { name: 'Subscribe' }).click();
  };
  await subscribe(email);
  await expect(page.locator('.message-success')).toContainText('Thank you for your subscription.');
  await subscribe(email.toUpperCase());
  await expect(page.locator('.message-error')).toContainText('This email address is already subscribed.');
});
