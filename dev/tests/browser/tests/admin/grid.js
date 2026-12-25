import { expect, ready } from '../shop.js';

/** A list of the admin with its search, filters and sorting: orders, products, customers and others. */
export class Grid {
  constructor(page) {
    this.page = page;
    // The header that stays on the screen while the list is scrolled is a table of its own, without rows
    this.table = page.locator('table.data-grid').filter({ has: page.locator('tbody tr.data-row') });
    this.rows = this.table.locator('tbody tr.data-row');
  }

  /** Open the list without the filters that the administrator used before. */
  async open(path) {
    await this.page.goto(path);
    await this.loaded();
    const clear = this.page.locator('.admin__data-grid-header .action-clear').filter({ visible: true });
    if (await clear.count()) {
      await clear.first().click();
      await this.loaded();
    }
  }

  async loaded() {
    await expect(this.page.locator('.admin__data-grid-header').first()).toBeVisible();
    await ready(this.page);
    await expect(this.page.locator('.admin__data-grid-loading-mask').filter({ visible: true })).toHaveCount(0);
  }

  async search(text) {
    const field = this.page.locator('.data-grid-search-control').filter({ visible: true }).first();
    await field.fill(text);
    await field.press('Enter');
    await this.loaded();
  }

  /** @param {Object<string, string>} values Text or the label of an option by the name of the field */
  async filter(values) {
    const button = this.page.locator('[data-action="grid-filter-expand"]').filter({ visible: true }).first();
    const panel = this.page.locator('.admin__data-grid-filters-wrap._show');
    // Until the scripts of the list are ready, the button does nothing
    await expect(async () => {
      if (!await panel.isVisible()) await button.click();
      await expect(panel).toBeVisible({ timeout: 2_000 });
    }).toPass();
    for (const [name, value] of Object.entries(values)) {
      const field = panel.locator(`[name="${name}"]`);
      if (await field.evaluate((element) => element.tagName) === 'SELECT') {
        await field.selectOption({ label: value });
      } else {
        await field.fill(value);
      }
    }
    await panel.getByRole('button', { name: 'Apply Filters' }).click();
    await this.loaded();
  }

  /** The texts of a column from the top of the list */
  async column(title) {
    const titles = await this.table.locator('thead th').allInnerTexts();
    const index = titles.findIndex((text) => text.trim() === title);
    expect(index, `The list has the column ${title}`).toBeGreaterThan(-1);
    return (await this.rows.locator(`td:nth-child(${index + 1})`).allInnerTexts()).map((text) => text.trim());
  }

  async sort(title) {
    await this.table.locator('thead th', { hasText: title }).first().click();
    await this.loaded();
  }
}
