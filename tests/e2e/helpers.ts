import type { Page } from '@playwright/test';

/**
 * 端到端共用工具（新仓：邮箱 + Fortify 登录）。
 *
 * 登录只在 setup 项目里做一次（见 auth.setup.ts），其余用例靠 storageState 复用会话，
 * 避免每条用例都走一遍登录表单触发 Fortify 限流。
 */

export const ADMIN_EMAIL = 'test@example.com';
export const ADMIN_PASSWORD = 'password';

/** 通过登录页表单登录，等页面离开 /login 后返回。 */
export async function login(page: Page): Promise<void> {
    await page.goto('/login');

    await page.locator('input[name="email"]').first().fill(ADMIN_EMAIL);
    await page.locator('input[name="password"]').first().fill(ADMIN_PASSWORD);
    await page.locator('button[type="submit"]').first().click();

    await page.waitForURL(
        (url) => !url.pathname.startsWith('/login'),
        { timeout: 15000 },
    );
}

/** 未登录的干净上下文，用于登录页相关用例。 */
export const ANONYMOUS_STATE = { cookies: [], origins: [] };
