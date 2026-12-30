import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

/**
 * 端到端测试固定跑在独立端口 + 独立 SQLite 库上：
 * 绝不复用 8000 端口上的本地服务（那是 .env 里的真实库），每次运行先 migrate:fresh --seed。
 * 需要调整端口或库文件时用 E2E_PORT / E2E_DATABASE 覆盖。
 * 前端资源：public/hot 存在时走正在运行的 Vite dev server；否则自动 npm run build。
 */
const port = Number(process.env.E2E_PORT ?? 8012);
const baseURL = `http://127.0.0.1:${port}`;
const database = path.resolve(
    process.cwd(),
    process.env.E2E_DATABASE ?? 'database/e2e.sqlite',
);

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 2 : 0,
    workers: 1,
    // 走 Vite dev server 时首次编译页面可能很慢，单条用例放宽到 60s
    timeout: 60000,
    expect: { timeout: 10000 },
    reporter: [
        ['html', { open: 'never' }],
        ['json', { outputFile: 'test-results/results.json' }],
        ['list'],
    ],
    use: {
        baseURL,
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
    },
    projects: [
        {
            name: 'setup',
            testMatch: /auth\.setup\.ts/,
        },
        {
            name: 'chromium',
            testIgnore: /auth\.setup\.ts/,
            dependencies: ['setup'],
            use: {
                ...devices['Desktop Chrome'],
                // 登录只在 setup 里做一次，其余用例复用会话，避免触发登录限流
                storageState: 'playwright/.auth/admin.json',
            },
        },
    ],
    webServer: {
        command: [
            `touch ${database}`,
            'test -f public/hot || npm run build',
            'php artisan migrate:fresh --seed --force',
            `php artisan serve --host=127.0.0.1 --port=${port} --no-reload`,
        ].join(' && '),
        url: baseURL,
        reuseExistingServer: false,
        timeout: 180000,
        env: {
            APP_ENV: 'local',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: database,
            DB_URL: '',
        },
    },
});
