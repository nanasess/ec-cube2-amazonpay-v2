import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'child_process';

// 請求先住所 (支払い方法) のない Amazon サンドボックスアカウントで,
// 住所のない会員が作られないことを確かめる (aka-bane/aka-bane.com#273).
const account = process.env.SANDBOX_NOADDRESS_BUYER_ACCOUNT;
const password = process.env.SANDBOX_NOADDRESS_BUYER_PASSWORD;

test.skip(!account || !password, 'SANDBOX_NOADDRESS_BUYER_ACCOUNT / SANDBOX_NOADDRESS_BUYER_PASSWORD が設定されていない');
// Amazon の画面の読み込みを待つため, 既定の 30 秒より長くする
test.describe.configure({ timeout: 120000 });

/**
 * 会員の件数を数える. CI と同じ PostgreSQL のコンテナ (docker-compose.pgsql.yml) を前提にする.
 */
const countCustomers = (): number => {
  const out = execFileSync('docker', [
    'compose', 'exec', '-T', '-e', 'PGPASSWORD=password', 'postgres',
    'psql', '-h', 'localhost', '-U', 'eccube_db_user', '-d', 'eccube_db', '-tAc',
    'SELECT count(*) FROM dtb_customer',
  ]);
  return Number(out.toString().trim());
};

const signInToAmazon = async (page: Page) => {
  await page.getByLabel('Eメールアドレス').fill(account as string);
  await page.getByLabel('パスワード').fill(password as string);
  await page.getByRole('button', { name: 'ログイン' }).click();
};

const addToCart = async (page: Page) => {
  await page.goto('https://localhost:4430/');
  await page.getByRole('heading', { name: 'おなべ' }).getByRole('link', { name: 'おなべ' }).click();
  await expect(page).toHaveURL('https://localhost:4430/products/detail.php?product_id=2');
  await page.getByRole('link', { name: 'カゴに入れる' }).click();
  await expect(page).toHaveURL(/\/cart\//);
};

const expectLoginRejected = async (page: Page) => {
  const message = page.getByText('Amazon アカウントでのログインを続けられません');
  await expect(message).toBeVisible({ timeout: 60000 });
  await expect(message).toContainText('請求先住所');
};

test('住所のない Amazon アカウントでは購入手続きの Amazon ログインが止まる', async ({ page }) => {
  const before = countCustomers();
  await addToCart(page);
  await page.getByRole('button', { name: '購入手続きへ' }).click();
  await page.locator('.amazonpay-button-view1').click();
  await signInToAmazon(page);

  await expect(page).toHaveURL(/^https:\/\/localhost:4430\/shopping\//, { timeout: 60000 });
  await expectLoginRejected(page);
  expect(countCustomers()).toBe(before);
});

test('住所のない Amazon アカウントではマイページの Amazon ログインが止まる', async ({ page }) => {
  const before = countCustomers();
  await page.goto('https://localhost:4430/mypage/login.php');
  await page.locator('.amazonpay-button-view1').click();
  await signInToAmazon(page);

  await expect(page).toHaveURL(/^https:\/\/localhost:4430\/mypage\//, { timeout: 60000 });
  await expectLoginRejected(page);
  expect(countCustomers()).toBe(before);
});

test('住所のない Amazon アカウントではカートの Amazon Pay ボタンから先に進めない', async ({ page }) => {
  const before = countCustomers();
  await addToCart(page);
  await page.locator('.amazonpay-button-view1').first().click();
  await signInToAmazon(page);

  // 支払い方法がないので, Amazon 側で止まり, お店には戻ってこない
  await page.waitForURL((url) => url.hostname !== 'localhost', { timeout: 60000 });
  await page.waitForLoadState('load');
  await page.waitForTimeout(10000);
  await test.info().attach('amazon-checkout', { body: await page.screenshot({ fullPage: true }), contentType: 'image/png' });
  await expect(page).not.toHaveURL(/^https:\/\/localhost:4430\//);
  expect(countCustomers()).toBe(before);
});
