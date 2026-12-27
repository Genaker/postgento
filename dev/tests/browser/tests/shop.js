import { execFileSync } from 'node:child_process';
import { test as base, expect } from '@playwright/test';

/** A page that fails the test if a script of the shop throws an error or the server answers with one. */
export const test = base.extend({
  // A message of the admin is shown once in a session, so tests that run at the same time need their own
  storageState: async ({ storageState }, use, info) => {
    await use(typeof storageState === 'string' ? storageState.replace('.json', `-${info.parallelIndex}.json`) : storageState);
  },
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

/** Search from the field at the top of the shop. */
export async function shopSearch(page, text) {
  await open(page, '/');
  await page.locator('#search').fill(text);
  await page.locator('#search').press('Enter');
  await expect(page.getByRole('heading', { level: 1 })).toContainText(text);
  await ready(page);
}

/** Open a closed part of a form in the admin by its name in the code. */
export async function expand(page, part) {
  await ready(page);
  await page.locator(`[data-index="${part}"] .fieldset-wrapper-title`).first().click();
}

/** Save a form of the admin and wait until its page is loaded again. */
export async function save(page, text, button = '#save-button') {
  await ready(page);
  const loaded = page.waitForEvent('load');
  await page.locator(button).click();
  await loaded;
  await expect(page.locator('#messages .message-success').filter({ hasText: text })).toBeVisible();
}

/** Add the open product to the cart. */
export async function addToCart(page, name) {
  await page.getByRole('button', { name: 'Add to Cart' }).click();
  await expect(page.locator('.message-success')).toContainText(`You added ${name}`);
}

/** Go through the first step of the checkout: the email of a guest, the address and the delivery. */
export async function fillShipping(page, email) {
  await open(page, '/checkout/');
  const shipping = page.locator('#shipping');
  if (email) await shipping.locator('#customer-email').fill(email);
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
}

/** Confirm the order in the second step and return its number. */
export async function placeOrder(page) {
  // The shop has one way to pay, by check or money order, and it is already chosen
  await expect(page.locator('.payment-method._active .payment-method-title')).toContainText('Check / Money order');
  await page.getByRole('button', { name: 'Place Order' }).click();
  await expect(page.locator('.page-title')).toHaveText('Thank you for your purchase!');
  const text = page.locator('.checkout-success');
  await expect(text).toContainText(/order (?:# is|number is): \d{9}/i);
  return (await text.innerText()).match(/\d{9}/)[0];
}

/** Register a new customer and return the email. Every run needs its own. */
export async function register(page) {
  const email = `ada.${Date.now()}.${Math.floor(Math.random() * 1e6)}@example.com`;
  await open(page, '/customer/account/create/');
  await page.locator('#firstname').fill('Ada');
  await page.locator('#lastname').fill('Buyer');
  await page.locator('#email_address').fill(email);
  await page.locator('#password').fill('Shop-Test-2026!');
  await page.locator('#password-confirmation').fill('Shop-Test-2026!');
  await page.getByRole('button', { name: 'Create an Account' }).click();
  await expect(page.locator('.message-success')).toContainText('Thank you for registering');
  return email;
}

/** Update the indexes as cron does every minute: a new shop waits for it. */
export function runCron() {
  execFileSync('php', ['-d', 'memory_limit=2G', 'dev/tests/browser/run-index-jobs.php'], {
    cwd: process.env.SHOP_ROOT || '../../..',
    stdio: 'inherit',
  });
}
