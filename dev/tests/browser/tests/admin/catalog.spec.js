import { test, expect, open, ready, addToCart, expand, runCron, save, shopSearch } from '../shop.js';

// More characters than a column of a usual text type holds in any database
const longText = (end) => `<p>${'Soft and warm. '.repeat(4_500)}</p><p>${end}</p>`;

test('a new simple product is found and sold in the shop', async ({ page }) => {
  const sku = `test-product-2-${Date.now()}`;
  const name = `Test Product 2 "Їжачок" & Größe 😀 ${sku.slice(-6)}`;
  await open(page, '/admin/catalog/product/new/set/4/type/simple/');
  // Without a SKU Magento would make one of the name
  await page.locator('[name="product[sku]"]').fill(sku);
  await page.locator('[name="product[name]"]').fill(name);
  await page.locator('[name="product[price]"]').fill('12.35');
  await page.locator('[name="product[quantity_and_stock_status][qty]"]').fill('5');
  await expand(page, 'content');
  await page.locator('[name="description"]').fill(longText('The end of the description'));
  await save(page, 'You saved the product.');

  runCron();
  await shopSearch(page, sku);
  await page.locator('.products-grid .product-item-link').first().click();
  await ready(page);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(name);
  await expect(page.locator('.product-info-main .price').first()).toHaveText('$12.35');
  await expect(page.locator('#description')).toContainText('The end of the description');
  await addToCart(page, 'Test Product 2');
});

test('a product with a SKU that is taken gets another one', async ({ page }) => {
  await open(page, '/admin/catalog/product/new/set/4/type/simple/');
  // The SKU is the same in capital letters too
  await page.locator('[name="product[sku]"]').fill('SILK-SCARF');
  await page.locator('[name="product[name]"]').fill(`Another Scarf ${Date.now()}`);
  await page.locator('[name="product[price]"]').fill('9');
  await save(page, 'You saved the product.');
  await expect(page.locator('#messages')).toContainText('SKU for product');
  await expect(page.locator('[name="product[sku]"]')).toHaveValue(/^SILK-SCARF-\d+$/);
});

test('a new category opens in the shop, and its old address leads to the new one', async ({ page }) => {
  const key = `hats-${Date.now()}`;
  await open(page, '/admin/catalog/category/add/store/0/parent/2/');
  await page.locator('[name="name"]').fill(`Hats ${key}`);
  await page.locator('label:has(~ input[name="include_in_menu"]), [data-index="include_in_menu"] label.admin__actions-switch-label')
    .first().click();
  await expand(page, 'search_engine_optimization');
  await page.locator('[name="url_key"]').fill(key);
  await save(page, 'You saved the category.', '#save');
  const edit = page.url();
  await open(page, `/${key}.html`);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Hats ${key}`);

  await open(page, edit);
  await expand(page, 'search_engine_optimization');
  await page.locator('[name="url_key"]').fill(`new-${key}`);
  await save(page, 'You saved the category.', '#save');
  await open(page, `/${key}.html`);
  await expect(page).toHaveURL(new RegExp(`/new-${key}\\.html$`));
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Hats ${key}`);
});

test('a page with a long text is shown complete', async ({ page }) => {
  const key = `about-${Date.now()}`;
  await open(page, '/admin/cms/page/new/');
  await page.locator('input[name="title"]').fill('About the shop');
  await expand(page, 'content');
  await page.locator('[name="content"]').fill(longText('Київ – Straße – the end of the page'));
  await expand(page, 'search_engine_optimisation');
  await page.locator('[name="identifier"]').fill(key);
  await save(page, 'You saved the page.', '#save-button');
  await open(page, `/${key}`);
  await expect(page.locator('.page-main')).toContainText('Київ – Straße – the end of the page');
});

test('a guest gets the discount of a coupon', async ({ page }) => {
  const code = `SAVE${Date.now()}`;
  await open(page, '/admin/sales_rule/promo_quote/new/');
  await page.locator('[name="name"]').fill(`Discount ${code}`);
  await page.locator('[name="website_ids"]').selectOption({ index: 0 });
  await page.locator('[name="customer_group_ids"]').selectOption({ label: 'NOT LOGGED IN' });
  await page.locator('[name="coupon_type"]').selectOption({ label: 'Specific Coupon' });
  await page.locator('[name="coupon_code"]').fill(code);
  await expand(page, 'actions');
  await page.locator('[name="discount_amount"]').fill('10');
  await save(page, 'You saved the rule.', '#save');

  await open(page, '/cotton-shirt.html');
  await addToCart(page, 'Cotton Shirt');
  await open(page, '/checkout/cart/');
  const apply = async (text) => {
    if (!await page.locator('#coupon_code').isVisible()) await page.locator('#block-discount-heading').click();
    await page.locator('#coupon_code').fill(text);
    await page.getByRole('button', { name: 'Apply Discount' }).click();
  };
  await apply('NO-SUCH-CODE');
  await expect(page.locator('.message-error')).toContainText('is not valid');
  await ready(page);
  await apply(code.toLowerCase());
  await expect(page.locator('.message-success')).toContainText('You used coupon code');
  await expect(page.locator('.cart-totals tr', { hasText: 'Discount' }).locator('.price')).toHaveText('-$3.00');
  await expect(page.locator('.cart-totals .grand.totals .price')).toHaveText('$32.00');
});
