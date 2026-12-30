<?php

if (! function_exists('domain_route_path')) {
    /**
     * 域路由文件路径辅助（重构方案 §2.4：routes/admin 按域拆分，各域 ServiceProvider 加载）。
     */
    function domain_route_path(string $domain): string
    {
        return base_path("routes/admin/{$domain}.php");
    }
}
