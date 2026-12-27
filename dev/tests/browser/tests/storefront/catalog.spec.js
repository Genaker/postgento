import { test, expect, open, ready } from '../shop.js';

const names = (page) => page.locator('.products-grid .product-item-link');

/** Open the category from the menu of the home page, as a visitor does. */
async function openCategory(page) {
  await open(page, '/');
  await page.locator('.navigation a', { hasText: 'Clothes' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Clothes');
  await ready(page);
}

test('the category shows its products with prices', async ({ page }) => {
  await openCategory(page);
  await expect(names(page)).toHaveCount(4);
  const shirt = page.locator('.product-item', { hasText: 'Cotton Shirt' });
  await expect(shirt.locator('.price')).toHaveText('$30.00');
  // The price of a configurable product is the lowest of its variants
  const sweater = page.locator('.product-item', { hasText: 'Wool Sweater' });
  await expect(sweater.locator('.price').first()).toHaveText('$50.00');
});

test('the category is sorted by price', async ({ page }) => {
  await openCategory(page);
  await page.locator('.toolbar-products').first().locator('#sorter').selectOption('price');
  await expect(page).toHaveURL(/product_list_order=price/);
  await expect(names(page)).toHaveText(['Silk Scarf', 'Cotton Shirt', 'Linen Shirt', 'Wool Sweater']);
});

test('filters by color and price narrow the category', async ({ page }) => {
  await openCategory(page);
  const filters = page.locator('#layered-filter-block');
  const choose = async (title, option) => {
    await ready(page);
    const link = filters.locator('.filter-options-content', { has: page.locator(`a[href*="${title}="]`) })
      .getByRole('link', { name: option });
    if (!await link.isVisible()) {
      await filters.locator('.filter-options-title', { hasText: new RegExp(`^\\s*${title}`, 'i') }).click();
    }
    await link.click();
  };

  await choose('color', /Blue/);
  await expect(filters.locator('.filter-current')).toContainText('Blue');
  await expect(names(page)).toHaveCount(2);
  await expect(page.locator('.products-grid')).toContainText('Linen Shirt');
  await expect(page.locator('.products-grid')).toContainText('Wool Sweater');

  await choose('price', /\$40\.00/);
  await expect(names(page)).toHaveText(['Linen Shirt']);

  await filters.getByRole('link', { name: 'Clear All' }).click();
  await expect(names(page)).toHaveCount(4);
});

test('the search finds products by name and by SKU', async ({ page }) => {
  const search = async (text) => {
    await page.locator('#search').fill(text);
    await page.locator('#search').press('Enter');
    await expect(page.getByRole('heading', { level: 1 })).toContainText(text);
    await ready(page);
  };
  await open(page, '/');
  await search('sweater');
  await expect(names(page)).toHaveText(['Wool Sweater']);
  await search('silk-scarf');
  await expect(names(page).first()).toHaveText('Silk Scarf');
  await search('qwertyuiop');
  await expect(page.locator('.message.notice')).toContainText('no results');
});

test('the advanced search finds a product by a part of the name and the price', async ({ page }) => {
  await open(page, '/catalogsearch/advanced/');
  await page.locator('#name').fill('SHIRT');
  await page.locator('#price').fill('25');
  await page.locator('#price_to').fill('35');
  await page.locator('#form-validate').getByRole('button', { name: 'Search' }).click();
  await expect(names(page)).toHaveText(['Cotton Shirt']);
});
