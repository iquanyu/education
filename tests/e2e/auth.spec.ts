import { expect, test } from '@playwright/test';
import { ANONYMOUS_STATE, login } from './helpers';

test.describe('认证测试', () => {
    // 认证用例必须从未登录状态开始，不能复用 setup 保存的会话
    test.use({ storageState: ANONYMOUS_STATE });

    test('应该显示登录页面', async ({ page }) => {
        await page.goto('/login');
        await expect(page.locator('h1, h2')).toContainText(/登录|Login/);
    });

    test('应该能够登录', async ({ page }) => {
        await login(page);
        await expect(page).not.toHaveURL(/\/login/);
    });

    test('密码错误时应该停留在登录页', async ({ page }) => {
        await page.goto('/login');
        await page.locator('input[name="phone"]').first().fill('13146148179');
        await page
            .locator('input[name="password"]')
            .first()
            .fill('wrong-password');
        await page.locator('button[type="submit"]').first().click();

        await expect(page).toHaveURL(/\/login/);
    });
});
