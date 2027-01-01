#!/usr/bin/env bash
# اختبار API الشركاء على نسخة مؤقتة وقاعدة مؤقتة: TEST_DB_USER وTEST_DB_PASS لمستخدم MySQL محلي يستطيع إنشاء قاعدة
set -euo pipefail
SRC=$(cd "$(dirname "$0")/../.." && pwd); T=$(mktemp -d); DB="partner_test_$$"; U=${TEST_DB_USER:-root}; PW=${TEST_DB_PASS:-}; H=${TEST_DB_HOST:-127.0.0.1}
trap 'kill $(jobs -p) 2>/dev/null || true; MYSQL_PWD="$PW" mysql -h "$H" -u "$U" -e "DROP DATABASE IF EXISTS $DB"; rm -rf "$T"' EXIT
# لا يخرج أي طلب إلى الإنترنت من الاختبارات: كل عنوان غير محلي يذهب إلى منفذ مغلق، فتكون النتيجة واحدة سواء كانت الشبكة مفتوحة أو مغلقة
export http_proxy=${TEST_PROXY:-http://127.0.0.1:9}; export https_proxy=$http_proxy HTTPS_PROXY=$http_proxy HTTP_PROXY=$http_proxy all_proxy=$http_proxy ALL_PROXY=$http_proxy no_proxy=127.0.0.1,localhost NO_PROXY=127.0.0.1,localhost
mkdir "$T/site"; tar -C "$SRC" --exclude=.git --exclude=config.php --exclude=uploads -cf - . | tar -C "$T/site" -xf -; mkdir -p "$T/site/uploads"
MYSQL_PWD="$PW" mysql -h "$H" -u "$U" -e "CREATE DATABASE $DB CHARACTER SET utf8mb4"
DB="$DB" U="$U" PW="$PW" H="$H" php -r '$k = base64_encode(random_bytes(32)); echo "<?php return " . var_export(["db_host" => getenv("H"), "db_name" => getenv("DB"), "db_user" => getenv("U"), "db_pass" => getenv("PW"), "db_port" => 3306, "app_key" => $k], true) . ";";' > "$T/site/config.php"
php -r 'require $argv[1] . "/app/demo/boot.php"; require $argv[1] . "/app/core.php"; run_migrations(db()); save_setting("app_version", APP_VERSION);' "$T/site"
export MOCK_STATE="$T/mock.json" ZERNIO_BASE=http://127.0.0.1:8791 AI_MOCK_BASE=http://127.0.0.1:8791 TEST_BASE=http://127.0.0.1:8790; echo '{}' > "$T/x"; : > "$MOCK_STATE"
php -S 127.0.0.1:8791 "$T/site/app/tests/mock.php" >"$T/mock.log" 2>&1 &
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8790 -t "$T/site" >"$T/web.log" 2>&1 &
sleep 1; php "$T/site/app/tests/partner_api.php" || { grep -vE "Accepted|Closing|\[200\]" "$T/web.log" | tail -${LOG:-15}; exit 1; }
# النشر بلا تكرار: خدمة تنشئ المنشور ثم ترد 504
export MOCK_POSTS="$T/posts.json" ZERNIO_BASE=http://127.0.0.1:8792 TEST_BASE2=http://127.0.0.1:8793; : > "$MOCK_POSTS"
PHP_CLI_SERVER_WORKERS=8 php -S 127.0.0.1:8792 "$T/site/app/tests/mock_posts.php" >"$T/mock2.log" 2>&1 &
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8793 -t "$T/site" >"$T/web2.log" 2>&1 &
sleep 1; php "$T/site/app/tests/posts_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/leads_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/vendors_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/content_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/content_check_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/kb_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/media_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/drive_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/grow_safe.php" || exit 1
php "$T/site/app/tests/designer_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/tenders_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/market_mail_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/sales_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/targets_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
# خادم بريد وهمي لتجربة القالب والرسائل الدورية
export MOCK_SMTP="$T/smtp.log" SMTP_PORT=8796; : > "$MOCK_SMTP"
php "$T/site/app/tests/mock_smtp.php" $SMTP_PORT >"$T/smtp.out" 2>&1 &
sleep 0.5; php "$T/site/app/tests/crmset_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/prospects_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/crm_move_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/invite_tender_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/roles_home_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/crm_iso_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/ads_report_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/crm_log_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/mail_sig_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/mail_signs_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/mail_pull_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/mail_pull_read_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_gallery_safe.php" || exit 1
php "$T/site/app/tests/home_safe.php" || exit 1
sleep 0.5; php "$T/site/app/tests/motion_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/pilot_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/crew_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/kb_lookup_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/voice_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/keep_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/acc_pic_safe.php" || exit 1
php "$T/site/app/tests/mail_calc_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_people_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_landed_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/nav_unread_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_tags_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_files_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_groups_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_auto_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_seq_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mail_items_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/mail_org_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/opps_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
sleep 0.5; php "$T/site/app/tests/opp_import_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/hooks_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/ai_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/capture_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/forms_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/team_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/applogin_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/admin_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
MOCK_SMTP="$T/smtp.log" SMTP_PORT=8796 php "$T/site/app/tests/cron_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/comp_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/adleads_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/adops_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web2.log" | tail -${LOG:-15}; exit 1; }
# الرسائل والتعليقات وواتساب بلا تكرار
export MOCK_MSGS="$T/msgs.json" ZERNIO_BASE=http://127.0.0.1:8794 TEST_BASE3=http://127.0.0.1:8795; : > "$MOCK_MSGS"
PHP_CLI_SERVER_WORKERS=10 php -S 127.0.0.1:8794 "$T/site/app/tests/mock_msgs.php" >"$T/mock3.log" 2>&1 &
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8795 -t "$T/site" >"$T/web3.log" 2>&1 &
sleep 1; php "$T/site/app/tests/msgs_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web3.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/sms_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web3.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/analytics_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web3.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/mcp_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web3.log" | tail -${LOG:-15}; exit 1; }
php "$T/site/app/tests/gmb_safe.php" || { grep -vE "Accepted|Closing|\[200\]|\[302\]" "$T/web3.log" | tail -${LOG:-15}; exit 1; }
