#!/bin/bash
#
# 课栈（新仓 education）一键更新脚本
# 与老仓 update.sh 的差异：先 mysqldump 备份（保留最近 7 份，失败即中止——P1-2），
# 备份失败不动代码、不进维护模式。
#
set -euo pipefail

echo "=========================================="
echo "  课栈 - 一键更新脚本"
echo "=========================================="

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="${PROJECT_DIR:-$(cd "$SCRIPT_DIR/.." && pwd)}"

echo "项目目录: $PROJECT_DIR"
cd "$PROJECT_DIR"

BACKUP_DIR="${BACKUP_DIR:-$PROJECT_DIR/storage/backups}"
KEEP_BACKUPS="${KEEP_BACKUPS:-7}"

echo ""
echo "[0/9] mysqldump 全量备份（保留最近 ${KEEP_BACKUPS} 份，失败即中止）..."
mkdir -p "$BACKUP_DIR"

DB_DATABASE="$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)"
DB_USERNAME="$(grep -E '^DB_USERNAME=' .env | cut -d= -f2)"
DB_PASSWORD="$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2-)"
DB_HOST="$(grep -E '^DB_HOST=' .env | cut -d= -f2)"

STAMP="$(date +%Y%m%d-%H%M%S)"
DUMP_FILE="$BACKUP_DIR/pre-update-${STAMP}.sql.gz"

export MYSQL_PWD="$DB_PASSWORD"
if ! mysqldump --single-transaction --routines --triggers -h"${DB_HOST:-127.0.0.1}" -u"$DB_USERNAME" "$DB_DATABASE" | gzip > "$DUMP_FILE"; then
    echo "错误: mysqldump 失败——数据库未备份，拒绝更新（资金红线）"
    unset MYSQL_PWD
    exit 1
fi
unset MYSQL_PWD

echo "    已备份: $DUMP_FILE"
ls -1t "$BACKUP_DIR"/pre-update-*.sql.gz 2>/dev/null | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm -f
echo "    当前备份保留 $(ls -1 "$BACKUP_DIR"/pre-update-*.sql.gz 2>/dev/null | wc -l) 份"

# 备份成功才允许失败时拉起站点
bring_site_up() {
    php artisan up || true
}
trap 'code=$?; bring_site_up; exit $code' EXIT

echo ""
echo "[1/9] 忽略本地修改并同步 origin/main..."
git fetch origin main
git reset --hard origin/main
# 未跟踪文件无法「忽略」：若与即将写入的路径同名会挡住同步
git clean -fd -- resources/js/actions resources/js/routes || true

echo ""
echo "[2/9] 更新 PHP 依赖..."
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader

echo ""
echo "[3/9] 安装前端依赖并构建..."
mem_kb=$(awk '/MemTotal:/ {print $2}' /proc/meminfo 2>/dev/null || true)
swap_kb=$(awk '/SwapTotal:/ {print $2}' /proc/meminfo 2>/dev/null || true)
# 2G 级机器在 rendering chunks 峰值仍会吃满内存；没有 Swap 时会拖死 SSH。
if [ -n "$mem_kb" ] && [ "$mem_kb" -lt 3500000 ]; then
    if [ -z "$swap_kb" ] || [ "$swap_kb" -lt 1000000 ]; then
        if [ ! -f /swapfile ]; then
            echo "    检测到小内存且无足够 Swap，创建 2G /swapfile..."
            fallocate -l 2G /swapfile 2>/dev/null || dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
            chmod 600 /swapfile
            mkswap /swapfile
            swapon /swapfile
            grep -q '/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
        elif ! swapon --show | grep -q '/swapfile'; then
            echo "    启用已有 /swapfile..."
            swapon /swapfile || true
        fi
    fi
fi
# 堆上限必须小于物理内存，给系统和 Swap 留余量。
if [ -z "${NODE_OPTIONS:-}" ]; then
    if [ -n "$mem_kb" ]; then
        heap_mb=$((mem_kb / 1024 - 900))
        if [ "$heap_mb" -lt 768 ]; then
            heap_mb=768
        fi
        if [ "$heap_mb" -gt 3072 ]; then
            heap_mb=3072
        fi
    else
        heap_mb=1536
    fi
    export NODE_OPTIONS="--max-old-space-size=${heap_mb}"
fi
echo "    NODE_OPTIONS=${NODE_OPTIONS}"
echo "    free -h:"; free -h || true
# 清掉曾固定钉死的旧 Rollup 原生包，避免与当前 rollup 版本错配后走慢路径。
rm -rf node_modules/@rollup/rollup-linux-x64-gnu node_modules/@rollup/rollup-win32-x64-msvc || true
npm install
npm run build

echo ""
echo "[4/9] 进入维护模式..."
php artisan down

echo ""
echo "[5/9] 数据库迁移..."
php artisan migrate --force

echo ""
echo "[6/9] 清除并重建缓存..."
php artisan optimize:clear
php artisan optimize

echo ""
echo "[7/9] 重启队列..."
php artisan queue:restart

echo ""
echo "[8/9] 退出维护模式..."
php artisan up

echo ""
echo "[9/9] 更新完成"
echo "=========================================="
