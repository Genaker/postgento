import { test as base, expect } from '@playwright/test';

/** A page that fails the test if a script of the shop throws an error or the server answers with one. */
export const test = base.extend({
  page: async ({ page }, use) => {
    const problems = [];
    page.on('pageerror', (error) => problems.push(`JavaScript: ${error.message}`));
    page.on('response', (response) => {
      if (response.status() >= 500) problems.push(`${response.status()}: ${response.url()}`);
    });
    await use(page);
    expect(problems).toEqual([]);
  },
});
export { expect };

/** Wait for the scripts of the page: until they are loaded, its buttons and lists do nothing. */
export const ready = (page) => page.waitForLoadState('networkidle');

export async function open(page, path) {
  await page.goto(path);
  await ready(page);
}
