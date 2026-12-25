import { test, expect, open, ready, addToCart, fillShipping, placeOrder } from '../shop.js';

async function expectTotals(page, subtotal, shipping, total) {
  const totals = page.locator('.opc-block-summary');
  await expect(totals.locator('.totals.sub .price')).toHaveText(subtotal);
  await expect(totals.locator('.totals.shipping .price')).toHaveText(shipping);
  await expect(totals.locator('.grand.totals .price')).toHaveText(total);
}

test('a guest places an order', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await addToCart(page, 'Cotton Shirt');
  await fillShipping(page, 'guest@example.com');
  await expectTotals(page, '$30.00', '$5.00', '$35.00');
  await placeOrder(page);
  // The cart is empty again
  await open(page, '/checkout/cart/');
  await expect(page.locator('.cart-empty')).toContainText('You have no items in your shopping cart.');
});

test('a guest orders several products, one of them with a color', async ({ page }) => {
  await open(page, '/silk-scarf.html');
  await page.getByLabel('Qty').fill('2');
  await addToCart(page, 'Silk Scarf');
  await open(page, '/wool-sweater.html');
  await page.locator('.product-options-wrapper select').selectOption({ index: 1 });
  await addToCart(page, 'Wool Sweater');

  await fillShipping(page, 'guest@example.com');
  const summary = page.locator('.opc-block-summary');
  await summary.locator('.items-in-cart .title').click();
  await expect(summary.locator('.product-item')).toHaveCount(2);
  await expectTotals(page, '$90.00', '$15.00', '$105.00');
  await placeOrder(page);
});

test('the checkout does not go on without an address', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await addToCart(page, 'Cotton Shirt');
  await open(page, '/checkout/');
  await page.locator('#shipping #customer-email').fill('guest@example.com');
  await page.locator('#checkout-shipping-method-load').getByText('Flat Rate').waitFor();
  await ready(page);
  await page.getByRole('button', { name: 'Next' }).click();
  await expect(page.locator('#shipping .field-error').first()).toContainText('This is a required field.');
  await expect(page.getByRole('button', { name: 'Place Order' })).toBeHidden();
});
