import { test, expect, open, ready, runCron, save } from '../shop.js';
import { Grid } from '../admin/grid.js';

// These tests change what the whole shop shows, so they run after all the others, one after another.

const names = (page) => page.locator('.products-grid .product-item-link');

/** Choose an action for all indexes in Index Management. */
async function changeIndexes(page, action) {
  await open(page, '/admin/indexer/indexer/list/');
  await page.locator('#gridIndexer_massaction-mass-select').selectOption({ label: 'Select All' });
  await page.locator('#gridIndexer_massaction-select').selectOption({ label: action });
  await page.locator('#gridIndexer_massaction-form').getByRole('button', { name: 'Submit' }).click();
  const confirm = page.locator('.modal-popup._show').getByRole('button', { name: 'OK' });
  if (action.startsWith('Invalidate')) await confirm.click();
  await expect(page.locator('.message-success')).toContainText('indexer(s)');
}

async function changePrice(page, price) {
  // The list of products is not used: its filters belong to the tests of the lists
  await open(page, `/admin/catalog/product/edit/id/${await productId(page)}/`);
  await page.locator('[name="product[price]"]').fill(price);
  await save(page, 'You saved the product.');
}

async function productId(page) {
  await open(page, '/silk-scarf.html');
  return page.locator('#product_addtocart_form input[name="product"]').inputValue();
}

async function expectOrder(page, products) {
  await open(page, `/clothes.html?product_list_order=price&visit=${Date.now()}`);
  await expect(names(page)).toHaveText(products);
}

test('indexes are updated on save, by the schedule, and rebuilt when they are out of date', async ({ page }) => {
  const cells = (column) => page.locator(`#gridIndexer_table td.${column}`);
  const before = ['Silk Scarf', 'Cotton Shirt', 'Linen Shirt', 'Wool Sweater'];
  const after = ['Cotton Shirt', 'Silk Scarf', 'Linen Shirt', 'Wool Sweater'];
  await expectOrder(page, before);

  await changeIndexes(page, 'Update on Save');
  await expect(cells('indexer-mode').filter({ hasText: 'Update by Schedule' })).toHaveCount(0);
  await changePrice(page, '35');
  await expectOrder(page, after);

  await changeIndexes(page, 'Update by Schedule');
  await expect(cells('indexer-mode').filter({ hasText: 'Update on Save' })).toHaveCount(0);
  await changePrice(page, '20');
  await expectOrder(page, after);
  runCron();
  await expectOrder(page, before);

  await changeIndexes(page, 'Invalidate index');
  await expect(cells('indexer-status').filter({ hasText: 'Reindex required' }).first()).toBeVisible();
  runCron();
  await open(page, '/admin/indexer/indexer/list/');
  await expect(cells('indexer-status').filter({ hasText: 'Reindex required' })).toHaveCount(0);
  await expectOrder(page, before);
});

test('a price rule changes the prices in the shop until it is deleted', async ({ page }) => {
  const name = `Half price ${Date.now()}`;
  const price = page.locator('.product-info-main [data-price-type="finalPrice"] .price').first();
  await open(page, '/admin/catalog_rule/promo_catalog/new/');
  await page.locator('[name="name"]').fill(name);
  // A new rule is switched off
  await page.locator('[data-index="is_active"] .admin__actions-switch-label').click();
  await page.locator('[name="website_ids"]').selectOption({ index: 0 });
  await page.locator('[name="customer_group_ids"]').selectOption({ label: 'NOT LOGGED IN' });
  await page.locator('[data-index="actions"] .fieldset-wrapper-title').first().click();
  await page.locator('[name="discount_amount"]').fill('50');
  await page.locator('#save_and_apply').click();
  await expect(page.locator('#messages')).toContainText('You saved the rule.');
  runCron();
  await open(page, '/cotton-shirt.html');
  await expect(price).toHaveText('$15.00');

  await open(page, '/admin/catalog_rule/promo_catalog/');
  await page.locator('tr', { hasText: name }).locator('td').nth(1).click();
  await ready(page);
  await page.locator('#delete').click();
  await page.locator('.modal-popup._show').getByRole('button', { name: 'OK' }).click();
  await expect(page.locator('#messages')).toContainText('You deleted the rule.');
  await page.locator('#apply_rules').click();
  await expect(page.locator('#messages')).toContainText('Updated rules applied.');
  runCron();
  await open(page, '/cotton-shirt.html');
  await expect(price).toHaveText('$30.00');
});

test('the sales report counts the orders after its statistics are refreshed', async ({ page }) => {
  await open(page, '/admin/reports/report_statistics/');
  await page.locator('#gridRefreshStatistics_massaction-mass-select').selectOption({ label: 'Select All' });
  await page.locator('#gridRefreshStatistics_massaction-select').selectOption({ label: 'Refresh Lifetime Statistics' });
  await page.locator('#gridRefreshStatistics_massaction-form').getByRole('button', { name: 'Submit' }).click();
  const confirm = page.locator('.modal-popup._show').getByRole('button', { name: 'OK' });
  await confirm.click();
  await expect(page.locator('.message-success')).toContainText('You refreshed lifetime statistics.');

  await open(page, '/admin/reports/report_sales/sales/');
  const year = new Date().getFullYear();
  await page.locator('#sales_report_period_type').selectOption({ label: 'Year' });
  await page.locator('#sales_report_from').fill(`1/1/${year - 1}`);
  await page.locator('#sales_report_to').fill(`12/31/${year + 1}`);
  await page.locator('#filter_form_submit').click();
  await ready(page);
  const orders = page.locator('.data-grid tfoot .col-orders, .data-grid tr.totals .col-orders').first();
  // New orders are not counted. The tests before this one have refunded an order.
  expect(Number(await orders.innerText())).toBeGreaterThan(0);
});

test('a customer is created in the admin and found by a part of the name', async ({ page }) => {
  const email = `olena.${Date.now()}@example.com`;
  await open(page, '/admin/customer/index/new/');
  await page.locator('[name="customer[firstname]"]').fill('Олена');
  await page.locator('[name="customer[lastname]"]').fill("O'Größe");
  await page.locator('[name="customer[email]"]').fill(email);
  await save(page, 'You saved the customer.', '#save');

  runCron();
  const customers = new Grid(page);
  await customers.open('/admin/customer/index/');
  await customers.filter({ name: 'олена', email });
  await expect(customers.rows).toHaveCount(1);
  await expect(customers.rows).toContainText("Олена O'Größe");
});
