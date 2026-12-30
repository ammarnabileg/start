<?php
/**
 * تحديثات قاعدة البيانات.
 * كل تحديث له رقم ثابت. لا تعدّل تحديثاً قديماً أبداً، أضف واحداً جديداً بالأسفل.
 * صفحة setup تشغّل أي رقم لم يُشغَّل من قبل.
 */
return [
    '116_quote_hold' => [ // عرض كبير ينتظر اعتماد المدير: رقم من طلبه، وصفر يعني معتمد
        "ALTER TABLE quote_links ADD COLUMN hold INT UNSIGNED NOT NULL DEFAULT 0",
    ],
    '115_media_share_files' => [ // رابط تنزيل لملفات بعينها من البريد، لا لمجلد كامل
        "ALTER TABLE media_shares ADD COLUMN files VARCHAR(300) NOT NULL DEFAULT ''",
    ],
    '114_mail_marks' => [ // متابعة البريد: تأجيل وتذكير وإسناد، بلا عنوان الرسالة ولا نصها
        "CREATE TABLE IF NOT EXISTS mail_marks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            box_id INT NOT NULL,
            box VARCHAR(190) NOT NULL,
            conv CHAR(40) NOT NULL,
            kind VARCHAR(10) NOT NULL,
            slot INT UNSIGNED NOT NULL DEFAULT 0,
            user_id INT UNSIGNED NOT NULL,
            by_id INT UNSIGNED NOT NULL DEFAULT 0,
            msg VARCHAR(800) NOT NULL DEFAULT '',
            who VARCHAR(1300) NOT NULL DEFAULT '',
            since INT UNSIGNED NOT NULL DEFAULT 0,
            due INT UNSIGNED NOT NULL DEFAULT 0,
            told TINYINT(1) NOT NULL DEFAULT 0,
            UNIQUE KEY one (workspace_id, box_id, conv, kind, slot),
            INDEX mine (workspace_id, user_id, kind),
            INDEX due_at (kind, told, due),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '113_mail_templates' => [ // قوالب البريد المشتركة لأعضاء الشركة
        "CREATE TABLE IF NOT EXISTS mail_templates (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL DEFAULT 0,
            name VARCHAR(80) NOT NULL,
            code VARCHAR(30) NOT NULL DEFAULT '',
            subject VARCHAR(250) NOT NULL DEFAULT '',
            body MEDIUMTEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_code (workspace_id, code),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '112_quote_links' => [ // عرض السعر التفاعلي: نسخة ثابتة برابط سري، وما حدث عليها
        "CREATE TABLE IF NOT EXISTS quote_links (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            deal_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            token_enc VARCHAR(400) NOT NULL,
            data MEDIUMTEXT NOT NULL,
            rev INT UNSIGNED NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME NULL,
            opens INT UNSIGNED NOT NULL DEFAULT 0,
            devices TEXT NULL,
            secs VARCHAR(500) NULL,
            pick MEDIUMTEXT NULL,
            last_total DECIMAL(20,3) NULL,
            last_sec VARCHAR(10) NULL,
            last_seen_at DATETIME NULL,
            accepted_at DATETIME NULL,
            accepted_name VARCHAR(120) NULL,
            UNIQUE KEY tok (token_hash),
            INDEX ws_deal (workspace_id, deal_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS quote_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            link_id INT UNSIGNED NOT NULL,
            kind VARCHAR(12) NOT NULL,
            body VARCHAR(1000) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX link (link_id, id),
            FOREIGN KEY (link_id) REFERENCES quote_links(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '111_mail_notes' => [ // ملاحظات الفريق على محادثات البريد: box_id سالب للمشترك وموجب لصاحبه، وconv بصمة المحادثة
        "CREATE TABLE IF NOT EXISTS mail_notes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            box_id INT NOT NULL,
            conv CHAR(40) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            body VARCHAR(2000) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_conv (workspace_id, box_id, conv, id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '110_user_phones' => [ // أرقام واتساب أثبت المستخدم ملكيتها
        "CREATE TABLE IF NOT EXISTS user_phones (
            user_id INT UNSIGNED NOT NULL,
            phone VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, phone),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '109_wa_resets' => [ // أكواد استعادة كلمة المرور عبر واتساب
        "CREATE TABLE IF NOT EXISTS wa_resets (
            code VARCHAR(16) PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            state VARCHAR(10) NOT NULL DEFAULT 'wait',
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // حذف شركة الديمو وكل بياناتها نهائيًا
    '092_drop_demo' => [
        function (PDO $pdo) {
            $wid = (int)$pdo->query("SELECT value FROM settings WHERE name = 'demo_ws_id'")->fetchColumn();
            if ($wid <= 0) { try { $wid = (int)$pdo->query("SELECT id FROM workspaces WHERE name = '🎓 Demo' LIMIT 1")->fetchColumn(); } catch (Throwable $e) {} }
            if ($wid > 0) {
                $tabs = $pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'workspace_id'")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($tabs as $t) { try { $pdo->prepare('DELETE FROM `' . str_replace('`', '', $t) . '` WHERE workspace_id = ?')->execute([$wid]); } catch (Throwable $e) {} }
                try { $pdo->prepare('DELETE FROM workspaces WHERE id = ?')->execute([$wid]); } catch (Throwable $e) {}
            }
            $pdo->exec("DELETE FROM settings WHERE name IN ('demo_ws_id', 'demo_seed_v3')");
        },
    ],
    // رابط تفاصيل المنافسة من مصدرها الأصلي (البحرين/تنافس لهم روابط خاصة؛ اعتماد يُبنى من id_str/ref)
    '091_tender_url' => [
        "ALTER TABLE tenders ADD COLUMN url VARCHAR(500) NULL",
    ],
    // دولة المنافسة: مصادر خليجية متعددة (اعتماد=SA، مجلس المناقصات البحريني=BH...)، للفلترة حسب الدولة
    '090_tender_country' => [
        "ALTER TABLE tenders ADD COLUMN country CHAR(2) NOT NULL DEFAULT 'SA', ADD INDEX co (country)",
        "UPDATE tenders SET country = 'SA' WHERE src = 'etimad'",
    ],
    // SEO تقني متقدم: زحف كل صفحات المنافس وتدقيقها (مجاني، على مستوى الموقع لا الرئيسية فقط)
    '085_seo_crawl' => [
        "ALTER TABLE competitor_pages ADD COLUMN http SMALLINT UNSIGNED NULL",
        "ALTER TABLE competitor_pages ADD COLUMN title VARCHAR(320) NULL",
        "ALTER TABLE competitor_pages ADD COLUMN descr VARCHAR(400) NULL",
        "ALTER TABLE competitor_pages ADD COLUMN h1n SMALLINT UNSIGNED NULL",
        "ALTER TABLE competitor_pages ADD COLUMN words MEDIUMINT UNSIGNED NULL",
        "ALTER TABLE competitor_pages ADD COLUMN score TINYINT UNSIGNED NULL",
        "ALTER TABLE competitor_pages ADD COLUMN noindex TINYINT(1) NULL",
        "ALTER TABLE competitor_pages ADD COLUMN canon VARCHAR(400) NULL",
        "ALTER TABLE competitor_pages ADD COLUMN aud MEDIUMTEXT NULL",
        "ALTER TABLE competitor_pages ADD COLUMN audited_at DATETIME NULL",
        "ALTER TABLE competitor_pages ADD INDEX comp_audit (competitor_id, audited_at)",
        "ALTER TABLE competitor_site ADD COLUMN seo_crawl MEDIUMTEXT NULL",
        "ALTER TABLE competitor_site ADD COLUMN seo_crawl_at DATETIME NULL",
        "ALTER TABLE competitor_site ADD COLUMN robots TEXT NULL",
    ],
    // منع تكرار الرفع بالجملة: نفس (المحتوى + الحسابات + الميعاد) مايتعملش مرتين حتى لو اتعادت المحاولة/التشغيل
    '084_bulk_dedup' => [
        "CREATE TABLE IF NOT EXISTS bulk_dedup (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            dkey CHAR(40) NOT NULL,
            post_id VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_dkey (workspace_id, dkey),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    // طبقة الوكيل: مهمة يملكها الوكيل من الطلب للإغلاق (خطوات + حالة + سجل تدقيق)
    '083_agent_tasks' => [
        "CREATE TABLE IF NOT EXISTS agent_tasks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            token_id INT UNSIGNED NULL,
            goal VARCHAR(1000) NOT NULL DEFAULT '',
            status ENUM('open','running','waiting','done','failed','canceled') NOT NULL DEFAULT 'open',
            autonomous TINYINT(1) NOT NULL DEFAULT 1,
            context MEDIUMTEXT NULL,
            result MEDIUMTEXT NULL,
            error VARCHAR(600) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            closed_at DATETIME NULL,
            KEY ws_status (workspace_id, status),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS agent_task_steps (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            task_id INT UNSIGNED NOT NULL,
            seq INT UNSIGNED NOT NULL,
            action VARCHAR(60) NOT NULL,
            args MEDIUMTEXT NULL,
            note VARCHAR(400) NOT NULL DEFAULT '',
            requires_approval TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('pending','running','done','failed','skipped','waiting','approved') NOT NULL DEFAULT 'pending',
            is_error TINYINT(1) NOT NULL DEFAULT 0,
            result MEDIUMTEXT NULL,
            started_at DATETIME NULL,
            done_at DATETIME NULL,
            KEY task_seq (task_id, seq),
            FOREIGN KEY (task_id) REFERENCES agent_tasks(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    '082_crm_jobchange' => [
        // تتبّع تغيّر وظائف العملاء (من Apollo): الشركة السابقة، وقت التغيير، وقت آخر فحص
        "ALTER TABLE crm_leads
            ADD COLUMN job_prev VARCHAR(255) NULL,
            ADD COLUMN job_change_at DATETIME NULL,
            ADD COLUMN job_checked_at DATETIME NULL,
            ADD INDEX jc (workspace_id, job_checked_at)",
    ],
    '081_tender_region' => [
        // منطقة المنافسة (من اعتماد أو مستنبطة من اسم الفرع/الجهة) — لفلتر المنطقة في صفحة المنافسات
        "ALTER TABLE tenders ADD COLUMN region VARCHAR(120) NULL, ADD INDEX rg (region)",
    ],
    '080_ws_approval' => [
        // نظام موافقة المنصة على الشركات + الاشتراك. الأعمدة ليها قيم افتراضية آمنة:
        // الشركات الموجودة وقت التحديث تاخد approved/active تلقائيًا فمتتوقفش، وبعدين نعلّمها legacy=1.
        "ALTER TABLE workspaces
            ADD COLUMN approval_status VARCHAR(20) NOT NULL DEFAULT 'approved',
            ADD COLUMN sub_status VARCHAR(20) NOT NULL DEFAULT 'active',
            ADD COLUMN plan VARCHAR(40) NOT NULL DEFAULT '',
            ADD COLUMN legacy TINYINT(1) NOT NULL DEFAULT 0,
            ADD COLUMN reviewed_by INT UNSIGNED NULL,
            ADD COLUMN reviewed_at DATETIME NULL,
            ADD COLUMN reject_reason VARCHAR(400) NULL,
            ADD COLUMN sub_start DATE NULL,
            ADD COLUMN sub_end DATE NULL,
            ADD COLUMN payment_verified TINYINT(1) NOT NULL DEFAULT 0,
            ADD COLUMN admin_override TINYINT(1) NOT NULL DEFAULT 0,
            ADD COLUMN request_meta TEXT NULL",
        // كل الشركات القائمة = قديمة معتمدة (grandfathered)، تحتفظ بوصولها الحالي
        "UPDATE workspaces SET legacy = 1 WHERE approval_status = 'approved'",
        "ALTER TABLE workspaces ADD INDEX idx_approval (approval_status), ADD INDEX idx_sub (sub_status)",
        // سجل كامل لقرارات مالك المنصة على الشركات (اعتماد/رفض/إيقاف/اشتراك)
        "CREATE TABLE IF NOT EXISTS ws_approvals (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NULL,
            action VARCHAR(40) NOT NULL,
            old_state VARCHAR(60) NULL,
            new_state VARCHAR(60) NULL,
            reason VARCHAR(400) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY ws (workspace_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '079_mcp_actions' => [
        "CREATE TABLE IF NOT EXISTS mcp_actions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            token_id INT UNSIGNED NULL,
            type VARCHAR(40) NOT NULL,
            summary VARCHAR(400) NOT NULL DEFAULT '',
            payload MEDIUMTEXT NULL,
            status ENUM('pending','approved','rejected','done','failed') NOT NULL DEFAULT 'pending',
            result VARCHAR(600) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            resolved_at DATETIME NULL,
            KEY ws_status (workspace_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    '078_mcp_tokens' => [
        "CREATE TABLE IF NOT EXISTS mcp_tokens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL DEFAULT '',
            token_hash CHAR(64) NOT NULL,
            scopes VARCHAR(190) NOT NULL DEFAULT 'read',
            last_used_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_hash (token_hash),
            KEY ws (workspace_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    '001_initial' => [
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'editor',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS settings (
            name VARCHAR(100) PRIMARY KEY,
            value TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS activity_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            action VARCHAR(100) NOT NULL,
            details TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(64) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],

    // تعدد الشركات: كل شركة ليها مفتاح Zernio وفريق منفصل، ودعوات بلينك أو بالإيميل
    '002_workspaces' => [
        "CREATE TABLE IF NOT EXISTS workspaces (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            api_key TEXT NULL,
            profile_id VARCHAR(64) NULL,
            timezone VARCHAR(64) NOT NULL DEFAULT 'Africa/Cairo',
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // role: owner (صاحب الشركة) أو editor (محرر). status: active أو pending (دعوة مستنية رد)
        "CREATE TABLE IF NOT EXISTS workspace_users (
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'editor',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            invited_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (workspace_id, user_id),
            INDEX (user_id, status),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // لينكات الدعوة. email فاضي = لينك عام لأي حد معاه اللينك
        "CREATE TABLE IF NOT EXISTS workspace_invites (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            token CHAR(48) NOT NULL UNIQUE,
            email VARCHAR(190) NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'editor',
            created_by INT UNSIGNED NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (email),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // ترقية من الإصدار 1.0: الإعدادات القديمة تبقى أول شركة، والفريق القديم يتنقل ليها
        "INSERT INTO workspaces (name, api_key, profile_id, timezone)
         SELECT COALESCE((SELECT value FROM settings WHERE name = 'site_name'), 'الشركة الأولى'),
                (SELECT value FROM settings WHERE name = 'zernio_api_key'),
                (SELECT value FROM settings WHERE name = 'profile_id'),
                COALESCE((SELECT value FROM settings WHERE name = 'timezone'), 'Africa/Cairo')
         FROM DUAL
         WHERE NOT EXISTS (SELECT 1 FROM workspaces)
           AND EXISTS (SELECT 1 FROM settings WHERE name = 'zernio_api_key' AND value <> '')",

        "INSERT IGNORE INTO workspace_users (workspace_id, user_id, role, status)
         SELECT (SELECT MIN(id) FROM workspaces), id, IF(role = 'admin', 'owner', 'editor'), 'active' FROM users
         WHERE EXISTS (SELECT 1 FROM workspaces)",

        // users.role بقى: admin (مدير النظام: التحديث وإعدادات الموقع) أو user
        "UPDATE users SET role = 'user' WHERE role <> 'admin'",

        "ALTER TABLE activity_log ADD COLUMN workspace_id INT UNSIGNED NULL",

        "DELETE FROM settings WHERE name IN ('zernio_api_key', 'profile_id', 'timezone')",
    ],

    // 1.2.0: المفاتيح بقت في جدول connectors ومشفرة، عشان نقدر نضيف خدمات تانية بعدين
    '003_connectors' => [
        "CREATE TABLE IF NOT EXISTS connectors (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            provider VARCHAR(50) NOT NULL,
            credentials TEXT NOT NULL,
            settings TEXT NULL,
            info VARCHAR(255) NULL,
            checked_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY (workspace_id, provider),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        function (PDO $pdo) {
            $rows = $pdo->query("SELECT id, api_key, profile_id FROM workspaces WHERE api_key IS NOT NULL AND api_key <> ''")->fetchAll();
            foreach ($rows as $r) {
                // SQL مباشر (مش save_connector) عشان التحديث ده يفضل شغال حتى لو الجدول اتغير بعدين
                $pdo->prepare("INSERT IGNORE INTO connectors (workspace_id, provider, credentials, settings, info, checked_at) VALUES (?, 'zernio', ?, ?, '', NOW())")
                    ->execute([(int)$r['id'], encrypt_secret(json_encode(['api_key' => $r['api_key']])), json_encode($r['profile_id'] ? ['profile_id' => $r['profile_id']] : [])]);
            }
        },

        "ALTER TABLE workspaces DROP COLUMN api_key, DROP COLUMN profile_id",
    ],

    // 1.7.0: كل شركة تقدر تقفل الأقسام اللي مش بتستخدمها (قائمة JSON بالأقسام المقفولة)
    '004_workspace_modules' => [
        "ALTER TABLE workspaces ADD COLUMN disabled_modules TEXT NULL",
    ],

    // 1.9.0: لوحة إدارة النظام: إيقاف مستخدمين وشركات، وآخر دخول
    '005_admin' => [
        "ALTER TABLE users ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active', ADD COLUMN last_login_at DATETIME NULL",
        "ALTER TABLE workspaces ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active'",
        "ALTER TABLE activity_log ADD INDEX (user_id), ADD INDEX (workspace_id), ADD INDEX (action)",
    ],

    // 1.9.0: أكتر من اتصال لنفس الخدمة في الشركة الواحدة (كل اتصال ليه اسم)
    '006_multi_connections' => [
        "ALTER TABLE connectors ADD COLUMN label VARCHAR(120) NULL",
        "ALTER TABLE connectors ADD INDEX ws_provider (workspace_id, provider)",
        "ALTER TABLE connectors DROP INDEX workspace_id",
    ],

    // 2.1.0: أدوار مخصصة لكل شركة بصلاحيات يختارها المالك
    // workspace_users.role بقى: owner أو editor (أدوار جاهزة) أو r<رقم الدور> للأدوار المخصصة
    '007_roles' => [
        "CREATE TABLE IF NOT EXISTS workspace_roles (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            name VARCHAR(80) NOT NULL,
            permissions TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (workspace_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],

    // 2.3.0: التقارير والأهداف الشهرية والتنبيهات
    '008_reports' => [
        "CREATE TABLE IF NOT EXISTS report_schedules (
            workspace_id INT UNSIGNED PRIMARY KEY,
            recipients TEXT NULL,
            frequency VARCHAR(10) NOT NULL DEFAULT 'off',
            lang VARCHAR(5) NOT NULL DEFAULT 'en',
            last_sent DATETIME NULL,
            last_result VARCHAR(255) NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS report_goals (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            month CHAR(7) NOT NULL,
            metric VARCHAR(30) NOT NULL,
            target DOUBLE NOT NULL DEFAULT 0,
            achieved DOUBLE NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_month_metric (workspace_id, month, metric),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS alert_rules (
            workspace_id INT UNSIGNED NOT NULL,
            rule VARCHAR(30) NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            threshold DOUBLE NOT NULL DEFAULT 0,
            PRIMARY KEY (workspace_id, rule),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS alerts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            rule VARCHAR(30) NOT NULL,
            fingerprint VARCHAR(190) NOT NULL,
            data TEXT NULL,
            seen TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_fp (workspace_id, fingerprint),
            INDEX ws_seen (workspace_id, seen),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // وسوم محلية على المنشورات لمقارنة الأداء حسب الوسم (التحليلات)
    '009_post_tags' => [
        "CREATE TABLE IF NOT EXISTS post_tags (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            post_id VARCHAR(64) NOT NULL,
            tag VARCHAR(40) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_post_tag (workspace_id, post_id, tag),
            INDEX ws_tag (workspace_id, tag),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // سجل استهلاك الذكاء الاصطناعي: كل طلب بتكلفته، عشان حد الاستهلاك الشهري
    '010_ai_usage' => [
        "CREATE TABLE IF NOT EXISTS ai_usage (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            task VARCHAR(40) NOT NULL,
            provider VARCHAR(20) NOT NULL,
            model VARCHAR(160) NOT NULL,
            tokens_in INT UNSIGNED NOT NULL DEFAULT 0,
            tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
            cost DECIMAL(12,6) NULL,
            ok TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_time (workspace_id, created_at),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // تصنيف الذكاء الاصطناعي للمحادثات (بيشتغل في الخلفية)
    '011_ai_labels' => [
        "CREATE TABLE IF NOT EXISTS ai_labels (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            item_key VARCHAR(120) NOT NULL,
            category VARCHAR(20) NOT NULL DEFAULT '',
            sentiment VARCHAR(20) NOT NULL DEFAULT '',
            urgency TINYINT UNSIGNED NOT NULL DEFAULT 0,
            intent TINYINT(1) NOT NULL DEFAULT 0,
            summary VARCHAR(255) NOT NULL DEFAULT '',
            src_hash CHAR(32) NOT NULL DEFAULT '',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_item (workspace_id, item_key),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // قاعدة المعرفة: أقسام الشركة، والملفات المرفوعة متقسمة لأجزاء للبحث
    '012_knowledge_base' => [
        "CREATE TABLE IF NOT EXISTS kb_sections (
            workspace_id INT UNSIGNED NOT NULL,
            section VARCHAR(30) NOT NULL,
            data MEDIUMTEXT NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (workspace_id, section),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS kb_files (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            name VARCHAR(190) NOT NULL,
            mime VARCHAR(100) NOT NULL DEFAULT '',
            size INT UNSIGNED NOT NULL DEFAULT 0,
            method VARCHAR(30) NOT NULL DEFAULT '',
            content MEDIUMTEXT NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // حملات الرسائل: طابور بيتبعت على دفعات عشان الخدمة ماتقفش وماتتحظرش
    '013_campaigns' => [
        "CREATE TABLE IF NOT EXISTS msg_campaigns (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            name VARCHAR(160) NOT NULL,
            message TEXT NOT NULL,
            personalize TINYINT(1) NOT NULL DEFAULT 0,
            per_minute SMALLINT UNSIGNED NOT NULL DEFAULT 20,
            status VARCHAR(12) NOT NULL DEFAULT 'running',
            total INT UNSIGNED NOT NULL DEFAULT 0,
            sent INT UNSIGNED NOT NULL DEFAULT 0,
            failed INT UNSIGNED NOT NULL DEFAULT 0,
            skipped INT UNSIGNED NOT NULL DEFAULT 0,
            last_tick DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            finished_at DATETIME NULL,
            INDEX ws_status (workspace_id, status),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS msg_campaign_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campaign_id INT UNSIGNED NOT NULL,
            conv_id VARCHAR(120) NOT NULL,
            account_id VARCHAR(120) NOT NULL,
            name VARCHAR(190) NOT NULL DEFAULT '',
            platform VARCHAR(30) NOT NULL DEFAULT '',
            last_text VARCHAR(400) NOT NULL DEFAULT '',
            status VARCHAR(10) NOT NULL DEFAULT 'queued',
            error VARCHAR(255) NOT NULL DEFAULT '',
            sent_at DATETIME NULL,
            INDEX camp_status (campaign_id, status),
            FOREIGN KEY (campaign_id) REFERENCES msg_campaigns(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // أدوات الفريق في الرسائل: إسناد، حالة، ملاحظات داخلية، وردود محفوظة
    '014_inbox_team' => [
        "CREATE TABLE IF NOT EXISTS conv_meta (
            workspace_id INT UNSIGNED NOT NULL,
            conv_id VARCHAR(120) NOT NULL,
            assignee_id INT UNSIGNED NULL,
            state VARCHAR(12) NOT NULL DEFAULT 'open',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (workspace_id, conv_id),
            INDEX ws_assignee (workspace_id, assignee_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS conv_notes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            conv_id VARCHAR(120) NOT NULL,
            user_id INT UNSIGNED NULL,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_conv (workspace_id, conv_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS saved_replies (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            shortcut VARCHAR(40) NOT NULL,
            body TEXT NOT NULL,
            uses INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '015_lead_pipeline' => [
        "CREATE TABLE IF NOT EXISTS lead_meta (
            workspace_id INT UNSIGNED NOT NULL,
            lead_id VARCHAR(120) NOT NULL,
            campaign_id VARCHAR(120) NULL,
            stage VARCHAR(20) NOT NULL DEFAULT 'new',
            deal_value DECIMAL(14,2) NULL,
            note VARCHAR(500) NULL,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (workspace_id, lead_id),
            INDEX ws_campaign (workspace_id, campaign_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '016_ad_builder' => [
        "CREATE TABLE IF NOT EXISTS ad_builds (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            name VARCHAR(200) NOT NULL,
            platform VARCHAR(30) NOT NULL DEFAULT 'meta',
            data MEDIUMTEXT NOT NULL,
            state VARCHAR(20) NOT NULL DEFAULT 'draft',
            progress MEDIUMTEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX ws (workspace_id, updated_at),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '017_media_library' => [
        "CREATE TABLE IF NOT EXISTS media_files (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            folder VARCHAR(120) NOT NULL DEFAULT '',
            name VARCHAR(255) NOT NULL,
            mime VARCHAR(100) NOT NULL,
            size INT UNSIGNED NOT NULL DEFAULT 0,
            width INT UNSIGNED NULL,
            height INT UNSIGNED NULL,
            path VARCHAR(255) NOT NULL,
            public_url VARCHAR(1000) NULL,
            tags VARCHAR(500) NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_folder (workspace_id, folder),
            INDEX ws_created (workspace_id, created_at),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '018_media_hash' => [
        "ALTER TABLE media_files ADD COLUMN sha1 CHAR(40) NULL, ADD INDEX ws_sha (workspace_id, sha1)",
    ],
    '019_media_trash_star' => [
        "ALTER TABLE media_files ADD COLUMN deleted_at DATETIME NULL, ADD COLUMN starred TINYINT(1) NOT NULL DEFAULT 0, ADD INDEX ws_deleted (workspace_id, deleted_at)",
    ],
    '020_media_share_usage' => [
        "CREATE TABLE IF NOT EXISTS media_shares (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            token CHAR(40) NOT NULL,
            folder VARCHAR(120) NOT NULL DEFAULT '',
            expires_at DATETIME NULL,
            allow_download TINYINT(1) NOT NULL DEFAULT 1,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY tok (token),
            INDEX ws (workspace_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS media_usage (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            ctx VARCHAR(40) NOT NULL,
            ref VARCHAR(200) NULL,
            used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_file (workspace_id, file_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '021_media_ai' => [
        "ALTER TABLE media_files ADD COLUMN ai_desc VARCHAR(500) NULL, ADD COLUMN ai_at DATETIME NULL",
    ],
    '022_sms_gate' => [
        "CREATE TABLE IF NOT EXISTS sms_gate_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            direction ENUM('in','out') NOT NULL,
            phone VARCHAR(32) NOT NULL,
            body TEXT NOT NULL,
            ext_id VARCHAR(64) NULL,
            state VARCHAR(20) NOT NULL DEFAULT '',
            error VARCHAR(255) NULL,
            sim TINYINT UNSIGNED NULL,
            sent_by INT UNSIGNED NULL,
            seen TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_phone (workspace_id, phone, id),
            INDEX ws_ext (workspace_id, ext_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '023_crm' => [
        "CREATE TABLE IF NOT EXISTS crm_prefs (
            workspace_id INT UNSIGNED NOT NULL PRIMARY KEY,
            icp TEXT NULL,
            daily_limit INT UNSIGNED NOT NULL DEFAULT 20,
            next_page INT UNSIGNED NOT NULL DEFAULT 1,
            batch INT UNSIGNED NOT NULL DEFAULT 0,
            auto_assign TINYINT(1) NOT NULL DEFAULT 0,
            rr_last INT UNSIGNED NULL,
            hook_token CHAR(32) NULL,
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS crm_companies (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            ext_id VARCHAR(64) NOT NULL,
            name VARCHAR(255) NOT NULL,
            domain VARCHAR(255) NULL,
            industry VARCHAR(160) NULL,
            employees INT UNSIGNED NULL,
            city VARCHAR(120) NULL,
            country VARCHAR(120) NULL,
            logo VARCHAR(500) NULL,
            linkedin VARCHAR(500) NULL,
            phone VARCHAR(40) NULL,
            people TEXT NULL,
            people_at DATETIME NULL,
            first_batch INT UNSIGNED NOT NULL DEFAULT 0,
            last_batch INT UNSIGNED NOT NULL DEFAULT 0,
            hidden TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_ext (workspace_id, ext_id),
            INDEX ws_batch (workspace_id, last_batch),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS crm_leads (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            source VARCHAR(20) NOT NULL DEFAULT 'manual',
            ext_id VARCHAR(64) NULL,
            company_id INT UNSIGNED NULL,
            company VARCHAR(255) NULL,
            name VARCHAR(255) NOT NULL,
            title VARCHAR(255) NULL,
            email VARCHAR(255) NULL,
            phone VARCHAR(40) NULL,
            phone_pending TINYINT(1) NOT NULL DEFAULT 0,
            linkedin VARCHAR(500) NULL,
            country VARCHAR(120) NULL,
            stage VARCHAR(20) NOT NULL DEFAULT 'new',
            deal_value DECIMAL(14,2) NULL,
            note TEXT NULL,
            tags VARCHAR(255) NULL,
            owner_id INT UNSIGNED NULL,
            next_at DATETIME NULL,
            next_note VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX ws_stage (workspace_id, stage),
            INDEX ws_ext (workspace_id, ext_id),
            INDEX ws_email (workspace_id, email),
            INDEX ws_phone (workspace_id, phone),
            INDEX ws_next (workspace_id, next_at),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS crm_reveals (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            person_ext_id VARCHAR(64) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_user_day (workspace_id, user_id, created_at),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '077_cp_item_logo' => [
        "ALTER TABLE cp_items ADD COLUMN media_raw TEXT NULL, ADD COLUMN logo TEXT NULL",
    ],
    '076_cp_jobs' => [
        "CREATE TABLE IF NOT EXISTS cp_jobs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            plan_id INT UNSIGNED NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            workspace_id INT UNSIGNED NOT NULL,
            kind VARCHAR(10) NOT NULL,
            slide TINYINT UNSIGNED NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'queued',
            ext_id VARCHAR(120) NULL,
            result TEXT NULL,
            error VARCHAR(300) NULL,
            tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX plan_st (plan_id, status),
            INDEX item_kind (item_id, kind)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE cp_items ADD COLUMN fmt VARCHAR(10) NULL",
    ],
    '075_cp_fix' => [
        "ALTER TABLE cp_items ADD COLUMN fix_tries TINYINT UNSIGNED NOT NULL DEFAULT 0",
    ],
    '074_cp_log' => [
        "ALTER TABLE cp_plans ADD COLUMN log MEDIUMTEXT NULL",
    ],
    '073_cp_media_ids' => [
        "ALTER TABLE cp_items ADD COLUMN media_ids TEXT NULL",
    ],
    '072_cp_humanized' => [
        "ALTER TABLE cp_items ADD COLUMN humanized TINYINT(1) NOT NULL DEFAULT 0",
    ],
    '071_content_plans' => [
        "CREATE TABLE IF NOT EXISTS cp_plans (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            name VARCHAR(160) NOT NULL,
            goal TEXT NOT NULL,
            cnt SMALLINT UNSIGNED NOT NULL DEFAULT 10,
            opts TEXT NULL,
            refs TEXT NULL,
            visual TEXT NULL,
            stage VARCHAR(12) NOT NULL DEFAULT 'outline',
            status VARCHAR(12) NOT NULL DEFAULT 'generating',
            error VARCHAR(500) NULL,
            fails TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX ws_st (workspace_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS cp_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            plan_id INT UNSIGNED NOT NULL,
            workspace_id INT UNSIGNED NOT NULL,
            seq SMALLINT UNSIGNED NOT NULL,
            topic TEXT NULL,
            linkedin TEXT NULL,
            x VARCHAR(600) NULL,
            headline VARCHAR(120) NULL,
            image_prompt TEXT NULL,
            video_prompt TEXT NULL,
            carousel TEXT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            media_id INT UNSIGNED NULL,
            post_id VARCHAR(64) NULL,
            scheduled_at DATETIME NULL,
            pub_error VARCHAR(300) NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX plan_seq (plan_id, seq),
            INDEX ws_st (workspace_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '070_tender_awards' => [
        "CREATE TABLE IF NOT EXISTS tender_awards (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            ukey CHAR(40) NOT NULL,
            ref VARCHAR(40) NULL,
            tender_name VARCHAR(500) NOT NULL,
            agency VARCHAR(255) NULL,
            branch VARCHAR(255) NULL,
            activity VARCHAR(255) NULL,
            ttype VARCHAR(80) NULL,
            url VARCHAR(600) NULL,
            published_at DATETIME NULL,
            winner VARCHAR(255) NOT NULL,
            award_sar DECIMAL(16,2) NOT NULL DEFAULT 0,
            total_sar DECIMAL(16,2) NOT NULL DEFAULT 0,
            award_type VARCHAR(40) NULL,
            bidders TEXT NULL,
            bidder_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            actor VARCHAR(80) NULL,
            kw VARCHAR(120) NULL,
            contact TEXT NULL,
            lead_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_key (workspace_id, ukey),
            INDEX ws_pub (workspace_id, published_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '069_kb_big_files' => [
        "ALTER TABLE kb_files ADD COLUMN read_state VARCHAR(12) NULL, ADD COLUMN read_fp VARCHAR(160) NULL, ADD COLUMN read_done INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN read_total INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN chars BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN chunked TINYINT(1) NOT NULL DEFAULT 0",
        "CREATE TABLE IF NOT EXISTS kb_chunks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            seq INT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            INDEX ws_file (workspace_id, file_id, seq),
            FULLTEXT KEY ft_body (body)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '068_kb_crawl_text' => [
        "ALTER TABLE kb_crawls ADD COLUMN chars BIGINT UNSIGNED NOT NULL DEFAULT 0",
        "ALTER TABLE kb_crawl_urls ADD COLUMN chars INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN title VARCHAR(255) NULL, ADD COLUMN txt MEDIUMBLOB NULL",
    ],
    '067_kb_crawl' => [
        "CREATE TABLE IF NOT EXISTS kb_crawls (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            root VARCHAR(500) NOT NULL,
            host VARCHAR(255) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'running',
            found INT UNSIGNED NOT NULL DEFAULT 0,
            done INT UNSIGNED NOT NULL DEFAULT 0,
            failed INT UNSIGNED NOT NULL DEFAULT 0,
            meta TEXT NULL,
            acc LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX ws_status (workspace_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS kb_crawl_urls (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            crawl_id INT UNSIGNED NOT NULL,
            h CHAR(40) NOT NULL,
            url VARCHAR(2000) NOT NULL,
            st TINYINT NOT NULL DEFAULT 0,
            UNIQUE KEY crawl_h (crawl_id, h),
            INDEX crawl_st (crawl_id, st, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '066_crm_trash' => [
        "CREATE TABLE IF NOT EXISTS crm_trash (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NULL,
            data LONGTEXT NOT NULL,
            deleted_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_time (workspace_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '065_booking_len' => [
        "ALTER TABLE crm_bookings ADD COLUMN len SMALLINT UNSIGNED NULL",
    ],
    '064_password_resets' => [
        "CREATE TABLE IF NOT EXISTS password_resets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY (token_hash), INDEX (user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '063_media_en_folders' => [
        // الفولدرات التلقائية بقت بأسماء إنجليزي
        "UPDATE media_files SET folder = 'AI Generated' WHERE folder IN ('مولدة بالذكاء الاصطناعي', 'مولدة بالذكاء الاصطناعى')",
        "UPDATE media_files SET folder = 'Designs' WHERE folder = 'التصميمات'",
        "UPDATE settings SET value = REPLACE(REPLACE(value, '\"مولدة بالذكاء الاصطناعي\"', '\"AI Generated\"'), '\"التصميمات\"', '\"Designs\"') WHERE name LIKE 'media\\_folders\\_%'", // الاسم كامل بين علامات التنصيص: مايلمسش فولدرات فيها نفس الكلمة
    ],
    '062_perf_company' => [
        // الشركات المستهدفة: ربط الشركة بالأشخاص (10 ثواني مع 20 ألف عميل)
        "ALTER TABLE crm_leads ADD INDEX ws_company (workspace_id, company_id)",
    ],
    '061_perf_indexes' => [
        // أداء مع بيانات كبيرة (+20 ألف عميل): الإحالات كانت بتعمل مقارنة كل عميل بكل عميل (162 ثانية)
        "ALTER TABLE crm_leads ADD INDEX ws_ref (workspace_id, referred_by)",
        "ALTER TABLE crm_leads ADD INDEX ws_link (workspace_id, link_code)",
        "ALTER TABLE crm_leads ADD INDEX ws_created (workspace_id, created_at)",
        "ALTER TABLE crm_leads ADD INDEX ws_owner (workspace_id, owner_id)",
        "ALTER TABLE crm_acts ADD INDEX ws_created (workspace_id, created_at)",
    ],
    '060_comp_b2b' => [
        "ALTER TABLE competitor_site ADD COLUMN b2b MEDIUMTEXT NULL",
        "ALTER TABLE competitor_site ADD COLUMN b2b_at DATETIME NULL",
    ],
    '059_plans_removed' => [
        "UPDATE crm_plan_runs SET state = 'stopped' WHERE state IN ('wait', 'due')",
    ],
    '058_comp_compare' => [
        "ALTER TABLE competitors ADD COLUMN is_self TINYINT(1) NOT NULL DEFAULT 0",
        "CREATE TABLE IF NOT EXISTS competitor_saved (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            competitor_id INT UNSIGNED NOT NULL,
            kind VARCHAR(10) NOT NULL,
            ref_id INT UNSIGNED NOT NULL,
            note VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_ref (workspace_id, kind, ref_id),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '057_comp_maps' => [
        "ALTER TABLE competitors ADD COLUMN maps TEXT NULL",
        "CREATE TABLE IF NOT EXISTS competitor_places (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            competitor_id INT UNSIGNED NOT NULL,
            place_id VARCHAR(120) NOT NULL,
            title VARCHAR(255) NULL,
            address VARCHAR(500) NULL,
            category VARCHAR(190) NULL,
            lat DECIMAL(10,7) NULL,
            lng DECIMAL(10,7) NULL,
            rating DECIMAL(2,1) NULL,
            reviews_count INT UNSIGNED NULL,
            hours TEXT NULL,
            url VARCHAR(700) NULL,
            closed TINYINT(1) NOT NULL DEFAULT 0,
            last_check DATETIME NULL,
            reviews_at DATETIME NULL,
            UNIQUE KEY comp_place (competitor_id, place_id),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_place_days (
            place_row INT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            rating DECIMAL(2,1) NULL,
            reviews_count INT UNSIGNED NULL,
            PRIMARY KEY (place_row, day),
            FOREIGN KEY (place_row) REFERENCES competitor_places(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            place_row INT UNSIGNED NOT NULL,
            ext_id VARCHAR(190) NOT NULL,
            stars TINYINT UNSIGNED NULL,
            text TEXT NULL,
            author VARCHAR(190) NULL,
            at DATETIME NULL,
            reply TEXT NULL,
            reply_at DATETIME NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY place_ext (place_row, ext_id),
            INDEX place_at (place_row, at),
            FOREIGN KEY (place_row) REFERENCES competitor_places(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '056_comp_site' => [
        "CREATE TABLE IF NOT EXISTS competitor_site (
            competitor_id INT UNSIGNED NOT NULL PRIMARY KEY,
            tech TEXT NULL,
            pay TEXT NULL,
            codes TEXT NULL,
            seo TEXT NULL,
            psi TEXT NULL,
            psi_at DATETIME NULL,
            domain TEXT NULL,
            domain_at DATETIME NULL,
            pages_n INT UNSIGNED NULL,
            sitemap_at DATETIME NULL,
            checked_at DATETIME NULL,
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_pages (
            competitor_id INT UNSIGNED NOT NULL,
            url_hash CHAR(32) NOT NULL,
            url VARCHAR(700) NOT NULL,
            lastmod DATE NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (competitor_id, url_hash),
            INDEX comp_seen (competitor_id, first_seen),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_site_days (
            competitor_id INT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            ok TINYINT(1) NOT NULL,
            ms INT UNSIGNED NULL,
            PRIMARY KEY (competitor_id, day),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '055_comp_ads' => [
        "CREATE TABLE IF NOT EXISTS competitor_ads (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            competitor_id INT UNSIGNED NOT NULL,
            ext_id VARCHAR(64) NOT NULL,
            page_name VARCHAR(190) NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            started DATE NULL,
            ended DATE NULL,
            platforms VARCHAR(190) NULL,
            body TEXT NULL,
            title VARCHAR(300) NULL,
            cta VARCHAR(80) NULL,
            link VARCHAR(700) NULL,
            format VARCHAR(20) NULL,
            thumb VARCHAR(700) NULL,
            variants SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NULL,
            UNIQUE KEY comp_ext (competitor_id, ext_id),
            INDEX comp_act (competitor_id, active),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_landing (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            competitor_id INT UNSIGNED NOT NULL,
            url VARCHAR(700) NOT NULL,
            url_hash CHAR(32) NOT NULL,
            title VARCHAR(300) NULL,
            h1 VARCHAR(300) NULL,
            descr VARCHAR(500) NULL,
            prices VARCHAR(500) NULL,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            fetched_at DATETIME NULL,
            UNIQUE KEY comp_url (competitor_id, url_hash),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE competitors ADD COLUMN ads_check DATETIME NULL",
    ],
    '054_comp_social2' => [
        "CREATE TABLE IF NOT EXISTS competitor_comments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            social_id INT UNSIGNED NOT NULL,
            post_ext VARCHAR(120) NOT NULL,
            ext_id VARCHAR(120) NOT NULL,
            parent_ext VARCHAR(120) NULL,
            author VARCHAR(190) NULL,
            text TEXT NULL,
            is_owner TINYINT(1) NOT NULL DEFAULT 0,
            at DATETIME NULL,
            UNIQUE KEY soc_ext (social_id, ext_id),
            INDEX soc_post (social_id, post_ext),
            FOREIGN KEY (social_id) REFERENCES competitor_social(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE competitor_posts ADD COLUMN views7 INT UNSIGNED NULL",
        "ALTER TABLE competitor_posts ADD COLUMN music VARCHAR(190) NULL",
        "ALTER TABLE competitor_social ADD COLUMN ext_url VARCHAR(500) NULL",
        "ALTER TABLE competitor_social ADD COLUMN comments_at DATETIME NULL",
    ],
    '053_comp_social' => [
        "CREATE TABLE IF NOT EXISTS competitor_social (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            competitor_id INT UNSIGNED NOT NULL,
            platform VARCHAR(20) NOT NULL,
            handle VARCHAR(190) NOT NULL,
            url VARCHAR(500) NOT NULL,
            name VARCHAR(190) NULL,
            followers INT UNSIGNED NULL,
            following INT UNSIGNED NULL,
            posts_count INT UNSIGNED NULL,
            bio TEXT NULL,
            avatar VARCHAR(500) NULL,
            last_check DATETIME NULL,
            last_ok TINYINT(1) NOT NULL DEFAULT 0,
            err VARCHAR(300) NULL,
            UNIQUE KEY comp_plat (competitor_id, platform),
            INDEX ws (workspace_id),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_social_days (
            social_id INT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            followers INT UNSIGNED NULL,
            posts_count INT UNSIGNED NULL,
            PRIMARY KEY (social_id, day),
            FOREIGN KEY (social_id) REFERENCES competitor_social(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_posts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            social_id INT UNSIGNED NOT NULL,
            ext_id VARCHAR(120) NOT NULL,
            url VARCHAR(500) NULL,
            type VARCHAR(20) NOT NULL DEFAULT 'image',
            caption TEXT NULL,
            thumb VARCHAR(700) NULL,
            hashtags TEXT NULL,
            mentions TEXT NULL,
            likes INT UNSIGNED NULL,
            comments INT UNSIGNED NULL,
            views INT UNSIGNED NULL,
            shares INT UNSIGNED NULL,
            paid TINYINT(1) NOT NULL DEFAULT 0,
            posted_at DATETIME NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            UNIQUE KEY soc_ext (social_id, ext_id),
            INDEX soc_time (social_id, posted_at),
            FOREIGN KEY (social_id) REFERENCES competitor_social(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '052_multi_contact' => [
        "ALTER TABLE crm_leads ADD COLUMN phones TEXT NULL",
        "ALTER TABLE crm_leads ADD COLUMN emails TEXT NULL",
    ],
    '051_designs' => [
        "CREATE TABLE IF NOT EXISTS designs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL,
            w SMALLINT UNSIGNED NOT NULL,
            h SMALLINT UNSIGNED NOT NULL,
            pages SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            data MEDIUMTEXT NOT NULL,
            thumb MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY ws_upd (workspace_id, updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '050_followup_notify' => [
        "ALTER TABLE crm_leads ADD COLUMN next_notified DATETIME NULL",
    ],
    '049_target_enrich' => [
        "ALTER TABLE crm_companies ADD COLUMN enriched_at DATETIME NULL",
        "ALTER TABLE crm_companies ADD COLUMN about VARCHAR(500) NULL",
    ],
    '048_target_source' => [
        "ALTER TABLE crm_companies ADD COLUMN source VARCHAR(12) NULL",
        "ALTER TABLE crm_companies ADD INDEX ws_src (workspace_id, source)",
    ],
    '047_tenders' => [
        "CREATE TABLE IF NOT EXISTS tenders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            src VARCHAR(20) NOT NULL DEFAULT 'etimad',
            ext_id BIGINT UNSIGNED NOT NULL,
            ref VARCHAR(40) NULL,
            id_str VARCHAR(80) NULL,
            name VARCHAR(500) NOT NULL,
            agency VARCHAR(255) NULL,
            branch VARCHAR(255) NULL,
            type VARCHAR(80) NULL,
            activity VARCHAR(255) NULL,
            booklet DECIMAL(12,2) NULL,
            published_at DATETIME NULL,
            inquiry_at DATETIME NULL,
            deadline DATETIME NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY src_ext (src, ext_id),
            INDEX dl (deadline),
            INDEX fs (first_seen)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS tender_marks (
            workspace_id INT UNSIGNED NOT NULL,
            tender_id INT UNSIGNED NOT NULL,
            status VARCHAR(12) NOT NULL,
            note VARCHAR(500) NULL,
            lead_id INT UNSIGNED NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (workspace_id, tender_id),
            INDEX ws_st (workspace_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '046_competitors' => [
        "CREATE TABLE IF NOT EXISTS competitors (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            name VARCHAR(120) NOT NULL,
            url VARCHAR(500) NOT NULL,
            links TEXT NULL,
            note VARCHAR(500) NULL,
            snap MEDIUMTEXT NULL,
            last_check DATETIME NULL,
            last_ok TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id, last_check)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS competitor_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            competitor_id INT UNSIGNED NOT NULL,
            kind VARCHAR(20) NOT NULL,
            title VARCHAR(255) NOT NULL,
            detail VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id, id),
            INDEX comp (competitor_id, id),
            FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '045_campaigns' => [
        "CREATE TABLE IF NOT EXISTS campaigns (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            name VARCHAR(190) NOT NULL,
            service VARCHAR(190) NOT NULL DEFAULT '',
            start_at DATE NULL,
            end_at DATE NULL,
            lp_slug VARCHAR(60) NOT NULL DEFAULT '',
            coupon VARCHAR(24) NULL,
            codes TEXT NULL,
            post_ids TEXT NULL,
            mode VARCHAR(10) NOT NULL DEFAULT 'draft',
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '044_ad_campaign' => [
        "ALTER TABLE crm_leads ADD COLUMN ad_campaign VARCHAR(64) NULL",
        "ALTER TABLE crm_leads ADD INDEX ws_adc (workspace_id, ad_campaign)",
    ],
    '043_crm_tasks' => [
        "CREATE TABLE IF NOT EXISTS crm_tasks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            lead_id INT UNSIGNED NULL,
            title VARCHAR(255) NOT NULL,
            due_at DATETIME NULL,
            done_at DATETIME NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_user (workspace_id, user_id, done_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE crm_leads ADD COLUMN pinned TINYINT(1) NOT NULL DEFAULT 0",
    ],
    '042_crm_custom' => [
        "ALTER TABLE crm_leads ADD COLUMN pipeline VARCHAR(20) NOT NULL DEFAULT 'sales'",
        "ALTER TABLE crm_leads ADD COLUMN custom TEXT NULL",
        "ALTER TABLE crm_leads ADD COLUMN unsub TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE crm_leads ADD COLUMN no_answer SMALLINT UNSIGNED NOT NULL DEFAULT 0",
        "ALTER TABLE crm_plan_runs ADD COLUMN last_seen_in DATETIME NULL",
    ],
    '041_capture' => [
        "ALTER TABLE crm_leads ADD COLUMN q_budget VARCHAR(60) NULL",
        "ALTER TABLE crm_leads ADD COLUMN q_when VARCHAR(10) NULL",
        "ALTER TABLE crm_leads ADD COLUMN referred_by INT UNSIGNED NULL",
    ],
    '040_engage' => [
        "CREATE TABLE IF NOT EXISTS post_coupons (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            code VARCHAR(24) NOT NULL,
            label VARCHAR(160) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_code (workspace_id, code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE crm_leads ADD COLUMN coupon VARCHAR(24) NULL",
    ],
    '039_post_ab' => [
        "CREATE TABLE IF NOT EXISTS post_ab (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            a_id VARCHAR(64) NOT NULL,
            b_id VARCHAR(64) NOT NULL,
            a_text VARCHAR(500) NOT NULL,
            b_text VARCHAR(500) NOT NULL,
            gap_hours SMALLINT UNSIGNED NOT NULL DEFAULT 24,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '038_post_evergreen' => [
        "CREATE TABLE IF NOT EXISTS post_evergreen (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            post_id VARCHAR(64) NOT NULL,
            every_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            next_at DATETIME NOT NULL,
            runs INT UNSIGNED NOT NULL DEFAULT 0,
            last_error VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_post (workspace_id, post_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '037_post_approvals' => [
        "CREATE TABLE IF NOT EXISTS post_approvals (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            draft_id VARCHAR(64) NULL,
            payload MEDIUMTEXT NOT NULL,
            extra TEXT NULL,
            want VARCHAR(40) NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            note VARCHAR(300) NULL,
            decided_by INT UNSIGNED NULL,
            decided_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_status (workspace_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '036_crm_more' => [
        "ALTER TABLE crm_leads ADD COLUMN lost_reason VARCHAR(60) NULL",
        "ALTER TABLE crm_bookings ADD COLUMN reminded_24 TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN reminded_1 TINYINT(1) NOT NULL DEFAULT 0",
    ],
    '035_crm_notifs' => [
        "CREATE TABLE IF NOT EXISTS crm_notifs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            lead_id INT UNSIGNED NULL,
            kind VARCHAR(20) NOT NULL,
            body VARCHAR(300) NOT NULL,
            seen TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_user (workspace_id, user_id, seen)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE crm_leads ADD COLUMN sla_notified DATETIME NULL, ADD COLUMN sla_moved DATETIME NULL",
    ],
    '034_post_links' => [
        "CREATE TABLE IF NOT EXISTS crm_links (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            code VARCHAR(16) NOT NULL,
            url VARCHAR(600) NOT NULL,
            label VARCHAR(160) NULL,
            clicks INT UNSIGNED NOT NULL DEFAULT 0,
            last_click DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY code (code),
            INDEX ws (workspace_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE crm_leads ADD COLUMN link_code VARCHAR(16) NULL",
    ],
    '033_crm_visits' => [
        "CREATE TABLE IF NOT EXISTS crm_visits (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            url VARCHAR(500) NOT NULL,
            hot TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_lead (workspace_id, lead_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '032_crm_bookings' => [
        "CREATE TABLE IF NOT EXISTS crm_bookings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NULL,
            start_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ws_start (workspace_id, start_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '031_crm_deals' => [
        "ALTER TABLE crm_leads ADD COLUMN won_at DATETIME NULL",
        "UPDATE crm_leads SET won_at = created_at WHERE stage = 'won'",
        "CREATE TABLE IF NOT EXISTS crm_deals (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            owner_id INT UNSIGNED NULL,
            title VARCHAR(190) NOT NULL,
            value DECIMAL(14,2) NOT NULL DEFAULT 0,
            status VARCHAR(10) NOT NULL DEFAULT 'open',
            close_at DATE NULL,
            closed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_lead (workspace_id, lead_id),
            INDEX ws_status (workspace_id, status, closed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '030_crm_mails' => [
        "CREATE TABLE IF NOT EXISTS crm_mails (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            token CHAR(32) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            opens INT UNSIGNED NOT NULL DEFAULT 0,
            clicks INT UNSIGNED NOT NULL DEFAULT 0,
            opened_at DATETIME NULL,
            clicked_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY tok (token),
            INDEX ws_lead (workspace_id, lead_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '029_crm_plans' => [
        "CREATE TABLE IF NOT EXISTS crm_plans (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            name VARCHAR(120) NOT NULL,
            steps TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS crm_plan_runs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            plan_id INT UNSIGNED NOT NULL,
            step SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            state VARCHAR(10) NOT NULL DEFAULT 'wait',
            started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            due_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_error VARCHAR(255) NULL,
            INDEX ws_due (workspace_id, state, due_at),
            INDEX ws_lead (workspace_id, lead_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '028_crm_form' => [
        "CREATE TABLE IF NOT EXISTS crm_form_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            ip VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_ip (workspace_id, ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '027_crm_apollo_plus' => [
        "ALTER TABLE crm_leads ADD COLUMN email_status VARCHAR(20) NULL, ADD COLUMN enriched_at DATETIME NULL",
        "CREATE TABLE IF NOT EXISTS crm_searches (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL,
            filters TEXT NOT NULL,
            seen MEDIUMTEXT NULL,
            new_ids TEXT NULL,
            new_count INT UNSIGNED NOT NULL DEFAULT 0,
            total INT UNSIGNED NOT NULL DEFAULT 0,
            run_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws (workspace_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '026_crm_social' => [
        "ALTER TABLE crm_leads ADD COLUMN src_url VARCHAR(500) NULL",
    ],
    '025_crm_acts' => [
        "CREATE TABLE IF NOT EXISTS crm_acts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            kind VARCHAR(20) NOT NULL,
            body VARCHAR(2000) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_lead (workspace_id, lead_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE crm_leads ADD COLUMN last_contact_at DATETIME NULL",
    ],
    '024_post_notes' => [
        "CREATE TABLE IF NOT EXISTS post_notes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            post_id VARCHAR(64) NOT NULL,
            user_id INT UNSIGNED NULL,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX ws_post (workspace_id, post_id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '081_cp_item_txt' => [
        "ALTER TABLE cp_items ADD COLUMN txt_opts TEXT NULL",
    ],
    // مستند التصميم القابل للإعادة (Fabric JSON) + قفل التعديل اليدوي: لا يُدهس عند إعادة التركيب
    '082_cp_item_design_doc' => [
        "ALTER TABLE cp_items ADD COLUMN design_doc MEDIUMTEXT NULL",
    ],
    // وسم استهلاك الذكاء بمرجع (مثل plan:123) لحساب التكلفة لكل حملة/منشور من بيانات ai_usage الحقيقية
    '083_ai_usage_ref' => [
        "ALTER TABLE ai_usage ADD COLUMN ref VARCHAR(40) NULL",
        "ALTER TABLE ai_usage ADD INDEX idx_ref (ref)",
    ],
    // سجل نسخ مستند التصميم (آخر نسخ محفوظة) للرجوع إليها دون فقدان
    '084_cp_item_doc_hist' => [
        "ALTER TABLE cp_items ADD COLUMN design_doc_hist MEDIUMTEXT NULL",
    ],
    // مراجع بصرية خاصة بكل منشور (تتجاوز مراجع الخطة عند التوليد) - JSON: {refs:[mediaIds], presets:[1..5], products:[mediaIds]}
    '085_cp_item_refs' => [
        "ALTER TABLE cp_items ADD COLUMN refs TEXT NULL",
    ],
    '092_invite_uses' => [
        "ALTER TABLE workspace_invites ADD COLUMN max_uses INT UNSIGNED NULL, ADD COLUMN uses INT UNSIGNED NOT NULL DEFAULT 0",
    ],
    // سجل نسخ أقسام قاعدة المعرفة: كان يُنشأ وقت الطلب وبلا ربط بالشركة، فتبقى نسخه بعد حذفها
    '093_kb_history' => [
        "CREATE TABLE IF NOT EXISTS kb_history (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, section VARCHAR(30) NOT NULL, data MEDIUMTEXT NOT NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX ws_sec (workspace_id, section, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "DELETE h FROM kb_history h LEFT JOIN workspaces w ON w.id = h.workspace_id WHERE w.id IS NULL",
        "ALTER TABLE kb_history DROP FOREIGN KEY kb_history_ws", // غير موجود في المرة الأولى (1091 يُتجاهل)؛ يجعل الإعادة آمنة
        "ALTER TABLE kb_history ADD CONSTRAINT kb_history_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE",
    ],
    // النماذج تُحفظ في settings، وحد TEXT (64 كيلوبايت) كان يمنع حفظها عند كثرتها. التوسيع لا يمس البيانات
    '094_settings_mediumtext' => [
        "ALTER TABLE settings MODIFY value MEDIUMTEXT NULL",
    ],
    '096_ad_aud_sync' => [
        "CREATE TABLE IF NOT EXISTS ad_aud_sync (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, conn_id VARCHAR(64) NOT NULL, acc_id VARCHAR(64) NOT NULL, platform VARCHAR(30) NOT NULL, audience_id VARCHAR(64) NOT NULL, name VARCHAR(200) NOT NULL, seg TEXT NULL, created_by INT UNSIGNED NOT NULL DEFAULT 0, state TINYINT(1) NOT NULL DEFAULT 1, fails SMALLINT UNSIGNED NOT NULL DEFAULT 0, last_at DATETIME NULL, last_add INT UNSIGNED NOT NULL DEFAULT 0, last_rem INT UNSIGNED NOT NULL DEFAULT 0, last_err VARCHAR(300) NULL, UNIQUE KEY ws_aud (workspace_id, audience_id), FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS ad_aud_people (sync_id INT UNSIGNED NOT NULL, h CHAR(32) NOT NULL, email VARCHAR(255) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', PRIMARY KEY (sync_id, h), FOREIGN KEY (sync_id) REFERENCES ad_aud_sync(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '097_ad_camp_items' => [
        "CREATE TABLE IF NOT EXISTS ad_camp_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, cid VARCHAR(80) NOT NULL, kind VARCHAR(8) NOT NULL, day DATE NULL, user_id INT UNSIGNED NULL, body VARCHAR(1000) NOT NULL DEFAULT '', done_at DATETIME NULL, created_by INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX camp (workspace_id, cid), INDEX mine (workspace_id, user_id, done_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '098_ad_report_links' => [
        "CREATE TABLE IF NOT EXISTS ad_report_links (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL, title VARCHAR(120) NOT NULL, ids TEXT NOT NULL, rng VARCHAR(40) NOT NULL, spend TINYINT(1) NOT NULL DEFAULT 0, snap MEDIUMTEXT NULL, snap_at DATETIME NULL, tried_at DATETIME NULL, due TINYINT(1) NOT NULL DEFAULT 0, blocked TINYINT(1) NOT NULL DEFAULT 0, expires_at DATETIME NOT NULL, revoked_at DATETIME NULL, views INT UNSIGNED NOT NULL DEFAULT 0, last_view_at DATETIME NULL, created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY tok (token_hash), KEY ws (workspace_id, revoked_at, expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '099_ad_approvals' => [
        "CREATE TABLE IF NOT EXISTS ad_approvals (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, build_id INT UNSIGNED NOT NULL, fp CHAR(32) NOT NULL, state VARCHAR(10) NOT NULL DEFAULT 'pending', note VARCHAR(300) NOT NULL DEFAULT '', asked_by INT UNSIGNED NOT NULL DEFAULT 0, decided_by INT UNSIGNED NULL, decided_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY b (workspace_id, build_id, id), KEY s (workspace_id, state)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '091_gcc_awards' => [
        "CREATE TABLE IF NOT EXISTS gcc_awards (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            src VARCHAR(20) NOT NULL DEFAULT 'gcc',
            ext_id BIGINT UNSIGNED NOT NULL,
            country CHAR(2) NOT NULL DEFAULT '',
            title VARCHAR(600) NOT NULL,
            client VARCHAR(400) NULL,
            winner VARCHAR(600) NULL,
            sector VARCHAR(160) NULL,
            value_text VARCHAR(300) NULL,
            awarded_at DATETIME NULL,
            published_at DATETIME NULL,
            url VARCHAR(600) NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY src_ext (src, ext_id),
            INDEX co (country),
            INDEX aw (awarded_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    '101_act_stages' => [ // مفتاحا المرحلتين مع سجل الانتقال (new>contacted)، فلا يتأثر حساب المدد بإعادة تسمية المراحل
        "ALTER TABLE crm_acts ADD COLUMN st VARCHAR(60) NULL",
    ],
    '100_notif_args' => [ // نص الإشعار الأصلي في body وقيمه هنا، فيُترجم بلغة القارئ
        "ALTER TABLE crm_notifs ADD COLUMN args TEXT NULL",
    ],
    '102_partner_api' => [ // API الشركاء: نظام خارجي يفتح شركات لعملائه، ولكل شركة مفتاحها وحدودها
        "CREATE TABLE IF NOT EXISTS partners (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            key_hash CHAR(64) NOT NULL,
            credentials TEXT NOT NULL,
            return_hosts VARCHAR(500) NOT NULL DEFAULT '',
            active TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY kh (key_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS partner_companies (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            partner_id INT UNSIGNED NOT NULL,
            ref VARCHAR(64) NOT NULL,
            workspace_id INT UNSIGNED NOT NULL,
            profile_id VARCHAR(64) NOT NULL DEFAULT '',
            key_hash CHAR(64) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            max_accounts INT UNSIGNED NOT NULL DEFAULT 3,
            max_posts INT UNSIGNED NOT NULL DEFAULT 60,
            max_ai INT UNSIGNED NOT NULL DEFAULT 100,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY pr (partner_id, ref),
            UNIQUE KEY ws (workspace_id),
            UNIQUE KEY kh (key_hash),
            FOREIGN KEY (partner_id) REFERENCES partners(id),
            FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS partner_calls (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            partner_id INT UNSIGNED NOT NULL,
            company_id INT UNSIGNED NULL,
            op VARCHAR(40) NOT NULL,
            request_id VARCHAR(80) NULL,
            req_hash CHAR(64) NULL,
            state VARCHAR(10) NOT NULL DEFAULT 'open',
            code VARCHAR(40) NOT NULL DEFAULT '',
            post_id VARCHAR(64) NULL,
            response MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY rq (company_id, request_id),
            INDEX co (company_id, op, created_at),
            INDEX pa (partner_id, created_at),
            INDEX po (company_id, post_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS partner_accounts (
            company_id INT UNSIGNED NOT NULL,
            account_id VARCHAR(64) NOT NULL,
            seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            confirmed_at DATETIME NULL,
            PRIMARY KEY (company_id, account_id),
            FOREIGN KEY (company_id) REFERENCES partner_companies(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS partner_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            company_id INT UNSIGNED NOT NULL,
            url VARCHAR(700) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX co (company_id),
            FOREIGN KEY (company_id) REFERENCES partner_companies(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // دخول مستخدمي الشركات من أنظمتهم (app/modules/ext_link.php)
    '103_ext_link' => [
        "CREATE TABLE IF NOT EXISTS xl_systems (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, key_hash CHAR(64) NOT NULL UNIQUE, home_url VARCHAR(300) NOT NULL DEFAULT '',
            active TINYINT(1) NOT NULL DEFAULT 1, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS xl_links (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, system_id INT UNSIGNED NOT NULL, workspace_id INT UNSIGNED NULL, ref VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL, code VARCHAR(40) NOT NULL UNIQUE,
            status VARCHAR(10) NOT NULL DEFAULT 'pending', role VARCHAR(20) NOT NULL DEFAULT 'editor', max_users INT UNSIGNED NULL, request TEXT NULL, note VARCHAR(300) NOT NULL DEFAULT '',
            requested_by INT UNSIGNED NULL, decided_by INT UNSIGNED NULL, decided_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY sw (system_id, workspace_id), UNIQUE KEY sr (system_id, ref), INDEX st (status),
            FOREIGN KEY (system_id) REFERENCES xl_systems(id) ON DELETE CASCADE, FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS xl_users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, link_id INT UNSIGNED NOT NULL, ext_id VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL, user_id INT UNSIGNED NULL, created TINYINT(1) NOT NULL DEFAULT 0, joined TINYINT(1) NOT NULL DEFAULT 0,
            name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'editor', status VARCHAR(5) NOT NULL DEFAULT 'on', last_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY le (link_id, ext_id), INDEX us (user_id),
            FOREIGN KEY (link_id) REFERENCES xl_links(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS xl_tickets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, hash CHAR(64) NOT NULL UNIQUE, xl_user_id INT UNSIGNED NOT NULL, kind VARCHAR(8) NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL,
            INDEX ex (expires_at), FOREIGN KEY (xl_user_id) REFERENCES xl_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS xl_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, system_id INT UNSIGNED NULL, link_id INT UNSIGNED NULL, user_id INT UNSIGNED NULL, op VARCHAR(20) NOT NULL, detail VARCHAR(190) NOT NULL DEFAULT '', ip VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX lk (link_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // عدّ منافسات الجهة في 90 يومًا: يقرأ الفهرس وحده بدل المرور على الجدول كله
    '104_tenders_agency' => [
        "ALTER TABLE tenders ADD INDEX ag_seen (agency, first_seen)",
    ],
    // من نفّذ العملية فعلًا إن كان مدير المنصة داخلًا بحساب المستخدم. فارغ = صاحب الحساب نفسه
    '105_activity_acted_by' => [
        "ALTER TABLE activity_log ADD COLUMN acted_by INT UNSIGNED NULL",
    ],
    // تذكير المتابعة بالبريد بعلامة مستقلة عن تنبيه الموقع. ما سبق التنبيه إليه لا يُرسل من جديد
    '106_crm_mail_notified' => [
        "ALTER TABLE crm_leads ADD COLUMN mail_notified DATETIME NULL",
        "UPDATE crm_leads SET mail_notified = next_notified, updated_at = updated_at WHERE next_notified IS NOT NULL",
    ],
    // عملة قيمة الصفقة في عملاء الإعلانات. فارغ = ما حُفظ قبل ذلك
    '107_lead_deal_cur' => [
        "ALTER TABLE lead_meta ADD COLUMN deal_cur CHAR(3) NULL",
    ],
    // وقت إزالة الشركة من القائمة، لنعرف من تواصل منها بعد ذلك. فارغ = أُزيلت قبل هذا الترحيل
    '108_company_hidden_at' => [
        "ALTER TABLE crm_companies ADD COLUMN hidden_at DATETIME NULL",
    ],
    '109_mcp_token_expiry' => [
        "ALTER TABLE mcp_tokens ADD COLUMN ttl_days SMALLINT UNSIGNED NULL, ADD COLUMN expires_at DATETIME NULL",
    ],
    // ربط العملاء بشركاتهم يبحث بالنطاق والاسم: كان يمر على كل شركات المساحة لكل عميل
    '117_company_lookup' => [
        "ALTER TABLE crm_companies ADD INDEX ws_dom (workspace_id, domain(64)), ADD INDEX ws_name (workspace_id, name(64))",
    ],
    // نوع المحذوف في عمود: كانت القائمة تبحث في نسخة السجل الكاملة لكل عميل محذوف
    '118_crm_trash_kind' => [
        "ALTER TABLE crm_trash ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'del'",
        "UPDATE crm_trash SET kind = 'merge' WHERE data LIKE '%\"merge\":{%'",
    ],
    // مسؤول الشركة، والشركة التي دُمجت في غيرها (مخفية وتحوّل من يصل بنطاقها إلى الباقية)، وما يلزم للتراجع
    '119_company_owner_merge' => [
        "ALTER TABLE crm_companies ADD COLUMN owner_id INT UNSIGNED NULL, ADD COLUMN merged_into INT UNSIGNED NULL, ADD COLUMN merge_undo MEDIUMTEXT NULL",
    ],
    // رابط واتساب مؤرشف: يختفي من القائمة ويبقى يعمل
    '120_link_archive' => [
        "ALTER TABLE crm_links ADD COLUMN archived TINYINT(1) NOT NULL DEFAULT 0",
    ],
    // ردود النماذج: حالة لكل رد وحذف يمكن التراجع عنه، وفهرس للقائمة، وجدول لملفات الردود (كان فتح الملف يبحث في نص كل الردود)، وآخر نسخ كل نموذج
    '121_form_responses' => [
        'CREATE TABLE IF NOT EXISTS frm_responses (id INT AUTO_INCREMENT PRIMARY KEY, workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL, lead_id INT NULL, answers MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (workspace_id, form_id, created_at)) DEFAULT CHARSET=utf8mb4',
        "ALTER TABLE frm_responses ADD COLUMN done TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN deleted_at DATETIME NULL, ADD INDEX fr_list (workspace_id, form_id, deleted_at, id)",
        "CREATE TABLE IF NOT EXISTS frm_files (name VARCHAR(40) NOT NULL PRIMARY KEY, workspace_id INT NOT NULL, response_id INT NOT NULL, INDEX (response_id)) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS frm_revs (id INT AUTO_INCREMENT PRIMARY KEY, workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL, user_id INT NULL, data MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (workspace_id, form_id, id)) DEFAULT CHARSET=utf8mb4",
    ],
    // هدف الشركة للصفقات ولقيمة المبيعات مكانه واحد: جدول الأهداف. ما كُتب من قبل في تقارير المبيعات يُنقل إليه، والموجود فيه يبقى
    '122_goals_one_place' => [
        "INSERT IGNORE INTO report_goals (workspace_id, month, metric, target, updated_at) SELECT w.id, RIGHT(s.name, 7), 'sales', CASE WHEN JSON_VALID(s.value) THEN JSON_UNQUOTE(JSON_EXTRACT(s.value, '$.team.value')) + 0 END, NOW() FROM settings s JOIN workspaces w ON s.name = CONCAT('crm_goals_', w.id, '_', RIGHT(s.name, 7)) WHERE s.name LIKE 'crm\\_goals\\_%' AND CASE WHEN JSON_VALID(s.value) THEN JSON_UNQUOTE(JSON_EXTRACT(s.value, '$.team.value')) + 0 ELSE 0 END > 0",
        "INSERT IGNORE INTO report_goals (workspace_id, month, metric, target, updated_at) SELECT w.id, RIGHT(s.name, 7), 'won', CASE WHEN JSON_VALID(s.value) THEN JSON_UNQUOTE(JSON_EXTRACT(s.value, '$.team.won')) + 0 END, NOW() FROM settings s JOIN workspaces w ON s.name = CONCAT('crm_goals_', w.id, '_', RIGHT(s.name, 7)) WHERE s.name LIKE 'crm\\_goals\\_%' AND CASE WHEN JSON_VALID(s.value) THEN JSON_UNQUOTE(JSON_EXTRACT(s.value, '$.team.won')) + 0 ELSE 0 END > 0",
    ],
    // آخر نشاط لكل عضو في صفحة الفريق كان يقرأ نشاط كل الشركات
    '123_activity_last_seen' => [
        "ALTER TABLE activity_log ADD INDEX al_ws_time (workspace_id, created_at, user_id)",
    ],
    // تغيير بريد الدخول: لا يسري قبل تأكيده من البريدين
    '124_email_changes' => [
        "CREATE TABLE IF NOT EXISTS email_changes (user_id INT UNSIGNED NOT NULL PRIMARY KEY, new_email VARCHAR(190) NOT NULL, tok_old CHAR(64) NOT NULL, tok_new CHAR(64) NOT NULL, ok_old DATETIME NULL, ok_new DATETIME NULL, fp CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, INDEX (tok_old), INDEX (tok_new)) DEFAULT CHARSET=utf8mb4",
    ],
    // قيمة الصفقة بالدينار والريال العماني ثلاث منازل: 1.255 كانت تصبح 1.26
    '125_deal_three_decimals' => [
        "ALTER TABLE lead_meta MODIFY deal_value DECIMAL(15,3) NULL",
        "ALTER TABLE crm_leads MODIFY deal_value DECIMAL(15,3) NULL",
        "ALTER TABLE crm_deals MODIFY value DECIMAL(15,3) NOT NULL DEFAULT 0",
    ],
    // محذوفات الموردين وطلبات التسعير: تُستعاد خلال 30 يومًا
    '126_vendor_trash' => [
        "CREATE TABLE IF NOT EXISTS vendor_trash (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, kind VARCHAR(10) NOT NULL, ref_id INT UNSIGNED NOT NULL, name VARCHAR(255) NULL, data LONGTEXT NOT NULL, deleted_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX ws_time (workspace_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // فتح مجلد في الوسائط كان يقرأ ملفات الشركة كلها: BINARY folder يعطّل الفهرس، والترتيب الثنائي في العمود نفسه يغني عنه
    '127_media_folder_index' => [
        "ALTER TABLE media_files MODIFY folder VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '', DROP INDEX ws_folder, ADD INDEX ws_folder (workspace_id, folder, deleted_at, created_at)",
        "ALTER TABLE media_files DROP INDEX ws_sha, ADD INDEX ws_sha (workspace_id, sha1, deleted_at)",
    ],
    // العملاء: ترتيب القائمة الافتراضي ومهام العميل الواحد من الفهرس
    '128_leads_list_index' => [
        "ALTER TABLE crm_leads ADD INDEX ws_pin (workspace_id, pinned, id)",
        "ALTER TABLE crm_tasks ADD INDEX ws_lead (workspace_id, lead_id, done_at)",
    ],
    // توقيع البريد بصوره: خارج settings التي تُقرأ مع كل صفحة
    '129_mail_sigs' => [
        "CREATE TABLE IF NOT EXISTS mail_sigs (user_id INT UNSIGNED NOT NULL, box VARCHAR(190) NOT NULL, html MEDIUMTEXT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (user_id, box)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    // الفرص: رقم العميل ورقمنا والملاحظات والمرحلة
    '130_crm_opps' => [
        "ALTER TABLE crm_deals ADD COLUMN ref VARCHAR(120) NOT NULL DEFAULT '', ADD COLUMN ref_key VARCHAR(80) NOT NULL DEFAULT '', ADD COLUMN our_ref VARCHAR(120) NOT NULL DEFAULT '', ADD COLUMN phase VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN note TEXT NULL, ADD INDEX ws_ref (workspace_id, ref_key), ADD INDEX ws_our (workspace_id, our_ref)",
    ],
    // حملات الرسائل: خياراتها وسبب توقفها في صفها لا في الإعدادات، وفهارس للطابور والقائمة. والاختصار الواحد لرد محفوظ واحد:
    // المكرر المطابق يُحذف، والمكرر المختلف يبقى باختصار مرقّم حتى لا يضيع نصه
    '131_msg_campaign_columns' => [
        "ALTER TABLE msg_campaigns ADD COLUMN only24 TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN resumed_at DATETIME NULL, ADD COLUMN pause_why VARCHAR(255) NULL, ADD INDEX ws_id (workspace_id, id)",
        "ALTER TABLE msg_campaign_items ADD INDEX camp_sent (campaign_id, sent_at)",
        "UPDATE msg_campaigns c JOIN settings s ON s.name = CONCAT('camp_only24_', c.id) SET c.only24 = 1 WHERE s.value = '1'",
        "UPDATE msg_campaigns c JOIN settings s ON s.name = CONCAT('camp_resumed_', c.id) SET c.resumed_at = s.value WHERE s.value LIKE '20__-__-__ __:__:__'",
        "DELETE FROM settings WHERE name LIKE 'camp\\_only24\\_%' OR name LIKE 'camp\\_resumed\\_%'",
        "ALTER TABLE saved_replies ADD COLUMN user_id INT UNSIGNED NULL",
        "DELETE a FROM saved_replies a JOIN saved_replies b ON b.workspace_id = a.workspace_id AND b.shortcut = a.shortcut AND b.id < a.id WHERE BINARY a.body = BINARY b.body",
        "UPDATE saved_replies a JOIN saved_replies b ON b.workspace_id = a.workspace_id AND b.shortcut = a.shortcut AND b.id < a.id SET a.shortcut = CONCAT(LEFT(a.shortcut, 28), '-', a.id)",
        "ALTER TABLE saved_replies ADD UNIQUE INDEX ws_short (workspace_id, shortcut)",
    ],
    // عدد أحرف كل نسخة سابقة يُحفظ في صفها (20 نسخة لكل قسم)، فلا يُقرأ محتواها كله لعرض القائمة
    '132_kb_history_chars' => [
        "ALTER TABLE kb_history ADD COLUMN chars INT UNSIGNED NULL",
    ],
    '133_media_sort_indexes' => [ // ترتيب المكتبة بالاسم، والمفضلة، بلا فرز في الذاكرة. إضافة فهارس مباشرة لا توقف القراءة ولا الكتابة
        "ALTER TABLE media_files ADD INDEX ws_name (workspace_id, deleted_at, name), ADD INDEX ws_star (workspace_id, starred, deleted_at, created_at)",
    ],
    '134_mail_seqs' => [ // متابعة تلقائية يكتبها العضو وتتوقف عند الرد. النص مشفّر
        "CREATE TABLE IF NOT EXISTS mail_seqs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            workspace_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            box VARCHAR(190) NOT NULL,
            tok CHAR(32) NOT NULL,
            rcpt VARCHAR(190) NOT NULL,
            body MEDIUMTEXT NOT NULL,
            step TINYINT UNSIGNED NOT NULL DEFAULT 0,
            n TINYINT UNSIGNED NOT NULL,
            state VARCHAR(10) NOT NULL,
            tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
            since INT UNSIGNED NOT NULL,
            due INT UNSIGNED NOT NULL,
            claimed INT UNSIGNED NOT NULL DEFAULT 0,
            last INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY tok (tok), KEY st (state, due), KEY us (user_id, state)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ],
    // مفتاح خدمة النشر الخاص بكل شركة شريك، مشفّر ومحدود بملفها
    '135_partner_company_keys' => [
        "ALTER TABLE partner_companies ADD COLUMN zernio_key VARCHAR(600) NOT NULL DEFAULT '' AFTER profile_id",
        "ALTER TABLE partner_companies ADD COLUMN closed_at DATETIME NULL",
    ],
];
