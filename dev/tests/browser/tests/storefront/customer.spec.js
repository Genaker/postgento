import { test, expect, open, ready, addToCart, fillShipping, placeOrder, register } from '../shop.js';

test('a visitor registers, logs out and logs in again', async ({ page }) => {
  const email = await register(page);
  await expect(page.locator('.box-information')).toContainText('Ada Buyer');
  await expect(page.locator('.box-information')).toContainText(email);

  await open(page, '/customer/account/logout/');
  await open(page, '/customer/account/login/');
  const form = page.locator('#login-form');
  await form.locator('#email').fill(email);
  await form.locator('#password').fill('wrong password');
  await form.getByRole('button', { name: 'Sign In' }).click();
  await expect(page.locator('.message-error')).toContainText('The account sign-in was incorrect');

  // The letters of an email can be capital
  await ready(page);
  await form.locator('#email').fill(email.toUpperCase());
  await form.locator('#password').fill('Shop-Test-2026!');
  await form.getByRole('button', { name: 'Sign In' }).click();
  await expect(page.locator('.box-information')).toContainText(email);
});

test('a customer keeps a product in the wish list and removes it', async ({ page }) => {
  await register(page);
  await open(page, '/cotton-shirt.html');
  await page.locator('.product-addto-links .towishlist').click();
  await expect(page.locator('.message-success')).toContainText('Cotton Shirt has been added to your Wish List.');
  const items = page.locator('.products-grid.wishlist .product-item');
  await expect(items).toHaveCount(1);
  await expect(items).toContainText('Cotton Shirt');
  await expect(items.locator('.price').first()).toHaveText('$30.00');

  // After another visit it is still there
  await open(page, '/wishlist/');
  await expect(items).toHaveCount(1);
  await items.hover();
  await items.locator('.btn-remove').click();
  await expect(page.locator('.message.info.empty')).toContainText('You have no items in your wish list.');
});

test('a customer places an order and finds it in the account', async ({ page }) => {
  await register(page);
  await open(page, '/cotton-shirt.html');
  await addToCart(page, 'Cotton Shirt');
  await fillShipping(page);
  const number = await placeOrder(page);

  await open(page, '/sales/order/history/');
  const row = page.locator('#my-orders-table tbody tr').filter({ hasText: number });
  await expect(row).toContainText('$35.00');
  await row.getByRole('link', { name: 'View Order' }).click();
  await ready(page);
  await expect(page.locator('.page-title')).toContainText(`Order # ${number}`);
  await expect(page.locator('#my-orders-table')).toContainText('Cotton Shirt');
  await expect(page.locator('.block-order-details-view')).toContainText('1 Congress Avenue');
  await expect(page.locator('.block-order-details-view')).toContainText('Check / Money order');

  // The address of the order is kept for the next one
  await open(page, '/customer/address/');
  await expect(page.locator('.box-address-shipping')).toContainText('1 Congress Avenue');
});
