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

/** Add the open product to the cart. */
export async function addToCart(page, name) {
  await page.getByRole('button', { name: 'Add to Cart' }).click();
  await expect(page.locator('.message-success')).toContainText(`You added ${name} to your shopping cart.`);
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
