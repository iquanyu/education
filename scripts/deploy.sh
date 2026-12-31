#!/bin/bash
#
# 课栈（新仓 education）首次部署脚本
# 与老仓 deploy.sh 的差异：首步 mysqldump 全量备份（保留最近 7 份，失败即中止——重构方案 P1-2 资金红线）。
#
set -euo pipefail

echo "=========================================="
echo "  课栈 - 首次部署脚本"
echo "=========================================="

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="${PROJECT_DIR:-$(cd "$SCRIPT_DIR/.." && pwd)}"
WEB_USER="${WEB_USER:-www-data}"

echo "项目目录: $PROJECT_DIR"
cd "$PROJECT_DIR"

BACKUP_DIR="${BACKUP_DIR:-$PROJECT_DIR/storage/backups}"
KEEP_BACKUPS="${KEEP_BACKUPS:-7}"

dump_database() {
    echo ""
    echo "[0] mysqldump 全量备份（保留最近 ${KEEP_BACKUPS} 份，失败即中止）..."
    mkdir -p "$BACKUP_DIR"

    DB_DATABASE="${DB_DATABASE:-$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)}"
    DB_USERNAME="${DB_USERNAME:-$(grep -E '^DB_USERNAME=' .env | cut -d= -f2)}"
    DB_PASSWORD="$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2-)"
    DB_HOST="${DB_HOST:-$(grep -E '^DB_HOST=' .env | cut -d= -f2)}"

    STAMP="$(date +%Y%m%d-%H%M%S)"
    DUMP_FILE="$BACKUP_DIR/pre-deploy-${STAMP}.sql.gz"

    # 单行转义密码传给 mysql 避免出现在 ps 里
    export MYSQL_PWD="$DB_PASSWORD"
    if ! mysqldump --single-transaction --routines --triggers -h"${DB_HOST:-127.0.0.1}" -u"$DB_USERNAME" "$DB_DATABASE" | gzip > "$DUMP_FILE"; then
        echo "错误: mysqldump 失败——数据库未备份，拒绝继续部署（资金红线）"
        unset MYSQL_PWD
        exit 1
    fi
    unset MYSQL_PWD

    echo "    已备份: $DUMP_FILE"

    # 只保留最近 KEEP_BACKUPS 份
    ls -1t "$BACKUP_DIR"/pre-deploy-*.sql.gz 2>/dev/null | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm -f
    echo "    当前备份保留 $(ls -1 "$BACKUP_DIR"/pre-deploy-*.sql.gz 2>/dev/null | wc -l) 份"
}

echo ""
echo "[1/12] 检查环境..."
PHP_VERSION=$(php -r "echo PHP_VERSION;")
NODE_VERSION=$(node -v 2>/dev/null || echo "未安装")
echo "PHP 版本: $PHP_VERSION"
echo "Node 版本: $NODE_VERSION"

if [[ ! "$PHP_VERSION" =~ ^8\.[2-4] ]]; then
    echo "错误: 需要 PHP 8.2 或更高版本"
    exit 1
fi

echo ""
echo "[2/12] 检查 .env 文件..."
if [ ! -f ".env" ]; then
    if [ -f ".env.production.example" ]; then
        cp .env.production.example .env
        echo "已从 .env.production.example 创建 .env 文件"
    else
        cp .env.example .env
        echo "已从 .env.example 创建 .env 文件"
    fi
    echo "请编辑 .env 文件配置数据库等信息后重新运行此脚本"
    exit 1
fi

echo ""
echo "[3/12] 生成应用密钥..."
php artisan key:generate --force

echo ""
echo "[4/12] 安装 PHP 依赖..."
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader

echo ""
echo "[5/12] 安装 Node 依赖..."
npm install

echo ""
echo "[6/12] 构建前端资源..."
npm run build

echo ""
# 首次部署 migrate 前先备份（此后每次 update.sh 也会备份）
dump_database

echo ""
echo "[7/12] 数据库迁移..."
php artisan migrate --force

echo ""
echo "[8/12] 设置目录权限..."
if id "$WEB_USER" &>/dev/null; then
    chown -R "$WEB_USER:$WEB_USER" "$PROJECT_DIR"
else
    echo "跳过 chown：用户 $WEB_USER 不存在（可设 WEB_USER=nginx 等）"
fi
chmod -R 775 "$PROJECT_DIR/storage"
chmod -R 775 "$PROJECT_DIR/bootstrap/cache"

echo ""
echo "[9/12] 清除缓存..."
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear

echo ""
echo "[10/12] 优化应用..."
php artisan optimize

echo ""
echo "[11/12] 配置定时任务..."
# 幂等：已有本项目的 crontab 行则不重复加
CRON_LINE="* * * * * cd $PROJECT_DIR && php artisan schedule:run >> /dev/null 2>&1"
if ! (crontab -l 2>/dev/null | grep -qF "$CRON_LINE"); then
    (crontab -l 2>/dev/null; echo "$CRON_LINE") | crontab -
fi
echo "定时任务已配置"

echo ""
echo "[12/12] 创建存储链接..."
php artisan storage:link

echo ""
echo "=========================================="
echo "  部署完成！"
echo "=========================================="
echo ""
echo "后续操作："
echo "1. 确保 .env 文件中的数据库配置正确"
echo "2. 确保 Web 服务器指向 public 目录"
echo "3. 如需使用队列，请配置 Supervisor"
echo "4. 切换演练见《切换演练手册.md》"
echo ""
