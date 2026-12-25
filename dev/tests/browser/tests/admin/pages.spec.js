import { test, expect, open } from '../shop.js';

const pages = {
  Invoices: 'sales/invoice',
  Shipments: 'sales/shipment',
  'Credit Memos': 'sales/creditmemo',
  'Default Category (ID: 2)': 'catalog/category',
  'Product Attributes': 'catalog/product_attribute',
  'Attribute Sets': 'catalog/product_set',
  Reviews: 'review/product',
  'Customer Groups': 'customer/group',
  'Customers Now Online': 'customer/online',
  'Catalog Price Rule': 'catalog_rule/promo_catalog',
  'Cart Price Rules': 'sales_rule/promo_quote',
  'Search Terms': 'search/term',
  'URL Rewrites': 'admin/url_rewrite',
  Pages: 'cms/page',
  Blocks: 'cms/block',
  'Orders Report': 'reports/report_sales/sales',
  'Ordered Products Report': 'reports/report_product/sold',
  Stores: 'admin/system_store',
  'Tax Rules': 'tax/rule',
  Users: 'admin/user',
  'Index Management': 'indexer/indexer/list',
  'Cache Management': 'admin/cache',
  Configuration: 'admin/system_config',
};

for (const [title, path] of Object.entries(pages)) {
  test(`the page ${title} opens`, async ({ page }) => {
    await open(page, `/admin/${path}/`);
    await expect(page.locator('.page-title').first()).toHaveText(title);
    await expect(page.locator('.message-error')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Something went wrong');
  });
}
