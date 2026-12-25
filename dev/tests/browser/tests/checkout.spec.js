import { test, expect, open } from './shop.js';

test('a guest places an order', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await page.getByRole('button', { name: 'Add to Cart' }).click();
  await expect(page.locator('.message-success')).toContainText('Cotton Shirt');

  await open(page, '/checkout/');
  const shipping = page.locator('#shipping');
  await shipping.locator('#customer-email').fill('guest@example.com');
  await shipping.getByLabel('First Name').fill('Ada');
  await shipping.getByLabel('Last Name').fill('Guest');
  await shipping.getByLabel('Street Address: Line 1').fill('1 Congress Avenue');
  await shipping.locator('[name="country_id"]').selectOption('US');
  await shipping.locator('[name="region_id"]').selectOption({ label: 'Texas' });
  await shipping.getByLabel('City').fill('Austin');
  await shipping.locator('[name="postcode"]').fill('78701');
  await shipping.getByLabel('Phone Number').fill('5555555555');
  await page.locator('#checkout-shipping-method-load').getByText('Flat Rate').waitFor();
  await page.getByRole('button', { name: 'Next' }).click();

  const totals = page.locator('.opc-block-summary');
  await expect(totals.locator('.totals.sub .price')).toHaveText('$30.00');
  await expect(totals.locator('.totals.shipping .price')).toHaveText('$5.00');
  await expect(totals.locator('.grand.totals .price')).toHaveText('$35.00');
  await page.getByRole('button', { name: 'Place Order' }).click();

  await expect(page.locator('.page-title')).toHaveText('Thank you for your purchase!');
  await expect(page.locator('.checkout-success')).toContainText(/order # is: \d{9}/);
  // The cart is empty again
  await open(page, '/checkout/cart/');
  await expect(page.locator('.cart-empty')).toContainText('You have no items in your shopping cart.');
});
