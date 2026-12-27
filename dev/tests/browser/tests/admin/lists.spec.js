import { test, expect, open, ready, addToCart, fillShipping, placeOrder, save } from '../shop.js';
import { Grid } from './grid.js';

// Magento keeps the filters of a list for each administrator, so the tests of the same list have to run one after
// another. Playwright does that with the tests of one file.

const numbers = (texts) => texts.map((text) => Number(text.replace(/[^\d.]/g, '')));

test('orders are searched, filtered and sorted', async ({ page }) => {
  const orders = new Grid(page);
  await orders.open('/admin/sales/order/');
  await orders.search('grace.hopper@example.com');
  await expect(orders.rows).toHaveCount(1);
  await expect(orders.rows).toContainText('Grace Hopper');

  await orders.open('/admin/sales/order/');
  await orders.filter({ status: 'Pending', 'base_grand_total[from]': '70', 'base_grand_total[to]': '80' });
  await expect(orders.rows).toHaveCount(1);
  await expect(orders.rows).toContainText('Alan Turing');

  await orders.open('/admin/sales/order/');
  await orders.sort('Grand Total (Base)');
  const up = numbers(await orders.column('Grand Total (Base)'));
  expect(up.length).toBeGreaterThan(1);
  expect(up).toEqual([...up].sort((a, b) => a - b));
  await orders.sort('Grand Total (Base)');
  const down = numbers(await orders.column('Grand Total (Base)'));
  expect(down).toEqual([...down].sort((a, b) => b - a));
});

test('products are searched, filtered and sorted', async ({ page }) => {
  const products = new Grid(page);
  await products.open('/admin/catalog/product/');
  await products.search('Silk Scarf');
  await expect(products.rows).toHaveCount(1);
  await expect(products.rows).toContainText('silk-scarf');

  await products.open('/admin/catalog/product/');
  await products.filter({ type_id: 'Configurable Product' });
  expect(await products.column('SKU')).toEqual(['wool-sweater']);

  await products.open('/admin/catalog/product/');
  await products.filter({ sku: 'shirt', 'price[from]': '40', 'price[to]': '50' });
  expect(await products.column('SKU')).toEqual(['linen-shirt']);

  await products.open('/admin/catalog/product/');
  await products.sort('Name');
  const names = await products.column('Name');
  expect(names.length).toBeGreaterThan(5);
  expect([names, [...names].reverse()]).toContainEqual([...names].sort((a, b) => a.localeCompare(b)));
});

test('customers are searched and filtered', async ({ page }) => {
  const customers = new Grid(page);
  await customers.open('/admin/customer/index/');
  await customers.search('Hopper');
  await expect(customers.rows).toHaveCount(1);
  await expect(customers.rows).toContainText('grace.hopper@example.com');

  await customers.open('/admin/customer/index/');
  await customers.filter({ email: 'turing' });
  await expect(customers.rows).toHaveCount(1);
  await expect(customers.rows).toContainText('Alan Turing');
});

test('an order from the shop is invoiced, shipped and refunded', async ({ page }) => {
  await open(page, '/cotton-shirt.html');
  await addToCart(page, 'Cotton Shirt');
  await fillShipping(page, 'ship.me@example.com');
  const number = await placeOrder(page);

  const orders = new Grid(page);
  await orders.open('/admin/sales/order/');
  await orders.search(number);
  await expect(orders.rows).toHaveCount(1);
  await orders.rows.getByRole('link', { name: 'View' }).click();
  await expect(page.locator('.page-title')).toHaveText(`#${number}`);
  await expect(page.locator('#order_status')).toHaveText('Pending');

  await ready(page);
  await page.locator('#order_invoice').click();
  await expect(page.locator('.page-title')).toHaveText('New Invoice');
  await ready(page);
  await page.getByRole('button', { name: 'Submit Invoice' }).click();
  await expect(page.locator('.message-success')).toContainText('The invoice has been created.');
  await expect(page.locator('#order_status')).toHaveText('Processing');

  await ready(page);
  await page.locator('#order_ship').click();
  await expect(page.locator('.page-title')).toHaveText('New Shipment');
  await ready(page);
  await page.getByRole('button', { name: 'Submit Shipment' }).click();
  await expect(page.locator('.message-success')).toContainText('The shipment has been created.');
  await expect(page.locator('#order_status')).toHaveText('Complete');

  await ready(page);
  await page.locator('#order_creditmemo').click();
  await expect(page.locator('.page-title')).toHaveText('New Memo');
  await ready(page);
  await page.getByRole('button', { name: 'Refund Offline' }).click();
  await expect(page.locator('.message-success')).toContainText('You created the credit memo.');
  await expect(page.locator('#order_status')).toHaveText('Closed');
});

test('a product is created, changed and deleted', async ({ page }) => {
  const name = `Test Hat ${Date.now()}`;
  await open(page, '/admin/catalog/product/new/set/4/type/simple/');
  await page.locator('[name="product[name]"]').fill(name);
  await page.locator('[name="product[price]"]').fill('12');
  await page.locator('[name="product[quantity_and_stock_status][qty]"]').fill('5');
  await save(page, 'You saved the product.');

  await ready(page);
  await page.locator('[name="product[price]"]').fill('15');
  await save(page, 'You saved the product.');

  const products = new Grid(page);
  await products.open('/admin/catalog/product/');
  await products.search(name);
  await expect(products.rows).toHaveCount(1);
  expect(await products.column('Price')).toEqual(['$15.00']);

  await products.rows.locator('.data-grid-checkbox-cell-inner').click();
  await page.locator('.admin__data-grid-header .action-select').filter({ visible: true }).first().click();
  await page.locator('.action-menu-item').filter({ visible: true, hasText: 'Delete' }).first().click();
  await page.locator('.modal-popup._show').getByRole('button', { name: 'OK' }).click();
  await expect(page.locator('.message-success').first()).toContainText('A total of 1 record(s) have been deleted.');
});
