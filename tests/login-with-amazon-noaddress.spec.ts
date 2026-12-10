import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'child_process';

// 請求先住所 (支払い方法) のない Amazon サンドボックスアカウントで,
// 住所のない会員が作られないことを確かめる (aka-bane/aka-bane.com#273).
const account = process.env.SANDBOX_NOADDRESS_BUYER_ACCOUNT;
const password = process.env.SANDBOX_NOADDRESS_BUYER_PASSWORD;

test.skip(!account || !password, 'SANDBOX_NOADDRESS_BUYER_ACCOUNT / SANDBOX_NOADDRESS_BUYER_PASSWORD が設定されていない');
// Amazon の画面の読み込みを待つため, 既定の 30 秒より長くする
test.describe.configure({ timeout: 120000 });
// リポジトリは公開で, playwright-report は誰でもダウンロードできる.
// trace は fill() に入れたパスワードを平文で残し, video と screenshot には Amazon アカウントの情報が映るので, 記録しない.
test.use({ trace: 'off', video: 'off', screenshot: 'off' });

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
  // どの画面で止まったかを見るため, URL のパスと見出しだけをログに出す (メールアドレスは伏せる)
  const headings = (await page.getByRole('heading').allInnerTexts())
    .map((text) => text.replace(/\S+@\S+/g, '***').trim())
    .filter((text) => text !== '');
  console.log(`Amazon checkout: ${new URL(page.url()).hostname}${new URL(page.url()).pathname} headings=${JSON.stringify(headings)}`);
  await expect(page).not.toHaveURL(/^https:\/\/localhost:4430\//);

  // 住所がないので, Amazon は住所の登録を求める
  await expect(page.getByText('住所を追加').first()).toBeVisible();

  // 続行のボタンを押せるかをログに出す. 押せる場合は押して, お店に戻らないことを確かめる
  const buttons = page.getByRole('button');
  const states: string[] = [];
  for (let i = 0; i < await buttons.count(); i++) {
    const button = buttons.nth(i);
    if (!(await button.isVisible())) {
      continue;
    }
    const name = (await button.innerText()).replace(/\S+@\S+/g, '***').replace(/\s+/g, ' ').trim();
    states.push(`${name}:${(await button.isEnabled()) ? 'enabled' : 'disabled'}`);
  }
  console.log(`Amazon checkout buttons: ${JSON.stringify(states)}`);
  const proceed = page.getByRole('button', { name: /続行|次へ|注文/ });
  if (await proceed.count() > 0 && await proceed.first().isEnabled()) {
    await proceed.first().click();
    await page.waitForTimeout(15000);
    console.log(`Amazon checkout after proceed: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
    await expect(page).not.toHaveURL(/^https:\/\/localhost:4430\//);
  }
  expect(countCustomers()).toBe(before);
});
