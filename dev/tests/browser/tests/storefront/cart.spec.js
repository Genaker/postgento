import { test, expect, open, ready, addToCart } from '../shop.js';

/** The total includes the flat rate for delivery, $5 for one product, which the shop adds a moment later. */
async function expectTotals(page, subtotal, total) {
  await expect(page.locator('.cart-totals .totals.sub .price')).toHaveText(subtotal);
  await expect(page.locator('.cart-totals .grand.totals .price')).toHaveText(total);
}

test('a guest buys a simple product', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Cotton Shirt');
  await expect(page.locator('.product-info-main .price').first()).toHaveText('$30.00');
  await page.getByLabel('Qty').fill('1');
  await addToCart(page, 'Cotton Shirt');

  await open(page, '/checkout/cart/');
  await expect(page.locator('.cart.item')).toHaveCount(1);
  await expect(page.locator('.cart.item')).toContainText('Cotton Shirt');
  await expectTotals(page, '$30.00', '$35.00');
});

test('a guest buys a configurable product after choosing a color', async ({ page }) => {
  await open(page, '/wool-sweater.html');
  const price = page.locator('.product-info-main .price-final_price .price').first();
  await expect(price).toHaveText('$50.00');
  const color = page.locator('.product-options-wrapper select');
  await expect(color.locator('option')).toHaveCount(3);

  await page.getByRole('button', { name: 'Add to Cart' }).click();
  await expect(page.locator('.product-options-wrapper div.mage-error')).toHaveText('This is a required field.');

  await color.selectOption({ index: await color.locator('option').allTextContents()
    .then((texts) => texts.findIndex((text) => text.startsWith('Blue'))) });
  await expect(price).toHaveText('$55.00');
  await addToCart(page, 'Wool Sweater');

  await open(page, '/checkout/cart/');
  await expect(page.locator('.cart.item .item-options')).toContainText('Blue');
  await expectTotals(page, '$55.00', '$60.00');
});

test('a guest changes the quantity in the cart and removes a product', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await addToCart(page, 'Cotton Shirt');
  await open(page, '/silk-scarf.html');
  await addToCart(page, 'Silk Scarf');
  await expect(page.locator('.minicart-wrapper .counter-number')).toHaveText('2');

  await open(page, '/checkout/cart/');
  await expectTotals(page, '$50.00', '$60.00');
  const shirt = page.locator('.cart.item', { hasText: 'Cotton Shirt' });
  await shirt.getByLabel('Qty').fill('3');
  await page.getByRole('button', { name: 'Update Shopping Cart' }).click();
  await expect(shirt.locator('.subtotal .price')).toHaveText('$90.00');
  await expectTotals(page, '$110.00', '$130.00');

  await ready(page);
  await page.locator('.cart.item', { hasText: 'Silk Scarf' }).locator('.action-delete').click();
  await expect(page.locator('.cart.item')).toHaveCount(1);
  await expectTotals(page, '$90.00', '$105.00');
});
