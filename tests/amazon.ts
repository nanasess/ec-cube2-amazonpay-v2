import { Page } from '@playwright/test';

/**
 * Amazon のログイン画面でメールアドレスとパスワードを入れて, ログインを押す.
 *
 * fill() は入力値をステップ名 (Fill "<value>") に含め, HTML レポートに残す.
 * レポートは公開の artifact になるので, ステップ名に引数が出ない evaluate() で値を入れる.
 */
export const signInToAmazon = async (page: Page, account: string, password: string) => {
  const setValue = (element: HTMLInputElement, value: string) => {
    element.value = value;
    element.dispatchEvent(new Event('input', { bubbles: true }));
    element.dispatchEvent(new Event('change', { bubbles: true }));
  };
  await page.getByLabel('Eメールアドレス').evaluate(setValue, account);
  await page.getByLabel('パスワード').evaluate(setValue, password);
  await page.getByRole('button', { name: 'ログイン' }).click();
};
