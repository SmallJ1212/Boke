#!/bin/bash
# blog-backup.sh — 站点每日备份（加固版 v2, 2026-12-13）
#
# 设计目标：任何一步失败都不会留下"看起来正常"的坏备份。
#   - 所有错误写日志，不再 2>/dev/null 静默吞掉
#   - 先写 .part 临时名，全部校验通过才改名落地
#   - 校验：gzip 完整性、文件大小下限、wp_posts 表存在、dump 完成标记
#   - 只导出 wordpress 库（不导 mysql 系统库，避免异机恢复覆盖账号表）
#   - 轮转只删"确认成功且超过 7 天"的备份
#
# 部署位置：/root/blog-backup.sh   cron: 30 3 * * *
# 日志：/root/backup.log
# 测试：OUT_ROOT=/tmp/bktest ./blog-backup.sh

set -uo pipefail

DATE=$(date +%F)
OUT_ROOT=${OUT_ROOT:-/www/backup}
OUT="$OUT_ROOT/$DATE"
LOG=/root/backup.log
DB=wordpress
MIN_SITE_BYTES=1048576   # 1 MB
MIN_DB_BYTES=40960       # 40 KB

log() { echo "[$(date '+%F %T')] $*" >> "$LOG"; }
die() {
  log "FAIL: $*"
  echo "FAIL: $*" >&2
  rm -rf "$OUT"
  exit 1
}

mkdir -p "$OUT" || die "cannot create $OUT"
log "=== start $DATE (root=$OUT_ROOT) ==="

# ---------- 1) 站点文件 ----------
TAR_TMP="$OUT/site.tar.gz.part"
# 注意：--exclude 必须写在路径参数之前，否则 GNU tar 视为 positional 并以失败退出
tar czf "$TAR_TMP" -C /www/wwwroot --exclude=wp-content/cache wordpress \
  > /dev/null 2>"$OUT/tar.err" || die "tar failed: $(tail -n 3 "$OUT/tar.err" 2>/dev/null)"

TAR_SIZE=$(stat -c %s "$TAR_TMP" 2>/dev/null || echo 0)
[ "$TAR_SIZE" -gt "$MIN_SITE_BYTES" ] || die "site.tar.gz too small: ${TAR_SIZE}B"
gzip -t "$TAR_TMP" || die "site.tar.gz gzip integrity failed"
# 先落清单再查，避免 pipefail + grep -q 的 SIGPIPE 误判
tar tzf "$TAR_TMP" > "$OUT/tar.list" 2>/dev/null || die "site.tar.gz unreadable"
grep -q '^wordpress/wp-config\.php$' "$OUT/tar.list" || die "site.tar.gz missing wp-config.php"
grep -q '^wordpress/wp-content/mu-plugins/' "$OUT/tar.list" || die "site.tar.gz missing mu-plugins"
grep -q '^wordpress/wp-content/uploads/' "$OUT/tar.list" || die "site.tar.gz missing uploads"
rm -f "$OUT/tar.list"

# ---------- 2) 数据库 ----------
MP=$(awk -F': ' '/mariadb_root_password/{print $2}' /root/applications.auth)
[ -n "$MP" ] || die "cannot read mariadb_root_password from /root/applications.auth"

DB_TMP="$OUT/db.sql.gz.part"
mysqldump -uroot -p"$MP" \
  --single-transaction --quick --lock-tables=false \
  --routines --events --triggers \
  --default-character-set=utf8mb4 \
  --databases "$DB" 2>"$OUT/dump.err" | gzip > "$DB_TMP"
DUMP_RC=${PIPESTATUS[0]}
[ "$DUMP_RC" -eq 0 ] || die "mysqldump failed rc=$DUMP_RC: $(tail -n 3 "$OUT/dump.err" 2>/dev/null)"

DB_SIZE=$(stat -c %s "$DB_TMP" 2>/dev/null || echo 0)
[ "$DB_SIZE" -gt "$MIN_DB_BYTES" ] || die "db.sql.gz too small: ${DB_SIZE}B (empty dump?)"
gzip -t "$DB_TMP" || die "db.sql.gz gzip integrity failed"
zcat "$DB_TMP" > /dev/null 2>&1 || die "db.sql.gz decompress failed"
zgrep -q 'CREATE TABLE .wp_posts.' "$DB_TMP" 2>/dev/null || die "db dump missing wp_posts"
zgrep -q 'Dump completed' "$DB_TMP" 2>/dev/null          || die "db dump incomplete (no completion marker)"

# ---------- 3) 全部通过才落地 ----------
mv "$TAR_TMP" "$OUT/site.tar.gz" || die "cannot finalize site.tar.gz"
mv "$DB_TMP"  "$OUT/db.sql.gz"   || die "cannot finalize db.sql.gz"
rm -f "$OUT/tar.err" "$OUT/dump.err"
printf '%s OK %s db=%s site=%s\n' "$DATE" "$(date '+%F %T')" "$DB_SIZE" "$TAR_SIZE" > "$OUT/_OK"

# ---------- 4) 轮转：只删成功且 >7 天的 ----------
for d in "$OUT_ROOT"/*/; do
  [ -d "$d" ] || continue
  name=$(basename "$d")
  case "$name" in
    20[0-9][0-9]-[0-9][0-9]-[0-9][0-9]) ;;
    *) continue ;;   # 不是日期目录，绝不碰（nginxBak/panel 等）
  esac
  [ "$name" = "$DATE" ] && continue
  # 有 _OK 标记，或是加固前留下的旧备份（两个文件都在且非空）
  if [ -f "$d/_OK" ] || { [ -s "$d/db.sql.gz" ] && [ -s "$d/site.tar.gz" ]; }; then
    if [ -n "$(find "$d" -maxdepth 0 -mtime +7 2>/dev/null)" ]; then
      rm -rf "$d" && log "rotated out $name"
    fi
  fi
done

log "=== OK $DATE db=$DB_SIZE site=$TAR_SIZE ==="
echo "backup ok: $OUT (db=${DB_SIZE}B site=${TAR_SIZE}B)"
