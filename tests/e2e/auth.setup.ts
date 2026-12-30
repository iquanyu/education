import { test as setup } from '@playwright/test';
import { login } from './helpers';

/**
 * 整个套件只登录一次，把会话存到 playwright/.auth/admin.json，
 * 后续用例通过 playwright.config.ts 里的 storageState 复用。
 */
export const AUTH_FILE = 'playwright/.auth/admin.json';

setup('登录并保存管理员会话', async ({ page }) => {
    await login(page);
    await page.context().storageState({ path: AUTH_FILE });
});
