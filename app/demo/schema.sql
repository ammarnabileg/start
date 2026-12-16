-- AIPush demo DB base schema (structure only, no data). Generated from the app's own schema.
SET FOREIGN_KEY_CHECKS=0;
/*M!999999\- enable the sandbox mode */ 
CREATE TABLE IF NOT EXISTS `competitor_social_days` (
  `social_id` int(10) unsigned NOT NULL,
  `day` date NOT NULL,
  `followers` int(10) unsigned DEFAULT NULL,
  `posts_count` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`social_id`,`day`),
  CONSTRAINT `competitor_social_days_ibfk_1` FOREIGN KEY (`social_id`) REFERENCES `competitor_social` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `alert_rules` (
  `workspace_id` int(10) unsigned NOT NULL,
  `rule` varchar(30) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `threshold` double NOT NULL DEFAULT 0,
  PRIMARY KEY (`workspace_id`,`rule`),
  CONSTRAINT `alert_rules_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_comments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `social_id` int(10) unsigned NOT NULL,
  `post_ext` varchar(120) NOT NULL,
  `ext_id` varchar(120) NOT NULL,
  `parent_ext` varchar(120) DEFAULT NULL,
  `author` varchar(190) DEFAULT NULL,
  `text` text DEFAULT NULL,
  `is_owner` tinyint(1) NOT NULL DEFAULT 0,
  `at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `soc_ext` (`social_id`,`ext_id`),
  KEY `soc_post` (`social_id`,`post_ext`),
  CONSTRAINT `competitor_comments_ibfk_1` FOREIGN KEY (`social_id`) REFERENCES `competitor_social` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `workspace_roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  `permissions` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `workspace_id` (`workspace_id`),
  CONSTRAINT `workspace_roles_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `media_usage` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `file_id` int(10) unsigned NOT NULL,
  `ctx` varchar(40) NOT NULL,
  `ref` varchar(200) DEFAULT NULL,
  `used_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_file` (`workspace_id`,`file_id`),
  CONSTRAINT `media_usage_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_searches` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `filters` text NOT NULL,
  `seen` mediumtext DEFAULT NULL,
  `new_ids` text DEFAULT NULL,
  `new_count` int(10) unsigned NOT NULL DEFAULT 0,
  `total` int(10) unsigned NOT NULL DEFAULT 0,
  `run_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `post_evergreen` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `post_id` varchar(64) NOT NULL,
  `every_days` smallint(5) unsigned NOT NULL DEFAULT 30,
  `next_at` datetime NOT NULL,
  `runs` int(10) unsigned NOT NULL DEFAULT 0,
  `last_error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_post` (`workspace_id`,`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_prefs` (
  `workspace_id` int(10) unsigned NOT NULL,
  `icp` text DEFAULT NULL,
  `daily_limit` int(10) unsigned NOT NULL DEFAULT 20,
  `next_page` int(10) unsigned NOT NULL DEFAULT 1,
  `batch` int(10) unsigned NOT NULL DEFAULT 0,
  `auto_assign` tinyint(1) NOT NULL DEFAULT 0,
  `rr_last` int(10) unsigned DEFAULT NULL,
  `hook_token` char(32) DEFAULT NULL,
  PRIMARY KEY (`workspace_id`),
  CONSTRAINT `crm_prefs_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ws_approvals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `admin_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `old_state` varchar(60) DEFAULT NULL,
  `new_state` varchar(60) DEFAULT NULL,
  `reason` varchar(400) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `lead_meta` (
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` varchar(120) NOT NULL,
  `campaign_id` varchar(120) DEFAULT NULL,
  `stage` varchar(20) NOT NULL DEFAULT 'new',
  `deal_value` decimal(14,2) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`workspace_id`,`lead_id`),
  KEY `ws_campaign` (`workspace_id`,`campaign_id`),
  CONSTRAINT `lead_meta_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_tasks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `lead_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `due_at` datetime DEFAULT NULL,
  `done_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_user` (`workspace_id`,`user_id`,`done_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_places` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `competitor_id` int(10) unsigned NOT NULL,
  `place_id` varchar(120) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `category` varchar(190) DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `rating` decimal(2,1) DEFAULT NULL,
  `reviews_count` int(10) unsigned DEFAULT NULL,
  `hours` text DEFAULT NULL,
  `url` varchar(700) DEFAULT NULL,
  `closed` tinyint(1) NOT NULL DEFAULT 0,
  `last_check` datetime DEFAULT NULL,
  `reviews_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `comp_place` (`competitor_id`,`place_id`),
  CONSTRAINT `competitor_places_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `post_approvals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `draft_id` varchar(64) DEFAULT NULL,
  `payload` mediumtext NOT NULL,
  `extra` text DEFAULT NULL,
  `want` varchar(40) NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'pending',
  `note` varchar(300) DEFAULT NULL,
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_status` (`workspace_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ad_builds` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `name` varchar(200) NOT NULL,
  `platform` varchar(30) NOT NULL DEFAULT 'meta',
  `data` mediumtext NOT NULL,
  `state` varchar(20) NOT NULL DEFAULT 'draft',
  `progress` mediumtext DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`,`updated_at`),
  CONSTRAINT `ad_builds_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_leads` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'manual',
  `ext_id` varchar(64) DEFAULT NULL,
  `company_id` int(10) unsigned DEFAULT NULL,
  `company` varchar(255) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `phone_pending` tinyint(1) NOT NULL DEFAULT 0,
  `linkedin` varchar(500) DEFAULT NULL,
  `country` varchar(120) DEFAULT NULL,
  `stage` varchar(20) NOT NULL DEFAULT 'new',
  `deal_value` decimal(14,2) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `tags` varchar(255) DEFAULT NULL,
  `owner_id` int(10) unsigned DEFAULT NULL,
  `next_at` datetime DEFAULT NULL,
  `next_note` varchar(255) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_contact_at` datetime DEFAULT NULL,
  `src_url` varchar(500) DEFAULT NULL,
  `email_status` varchar(20) DEFAULT NULL,
  `enriched_at` datetime DEFAULT NULL,
  `won_at` datetime DEFAULT NULL,
  `link_code` varchar(16) DEFAULT NULL,
  `sla_notified` datetime DEFAULT NULL,
  `sla_moved` datetime DEFAULT NULL,
  `lost_reason` varchar(60) DEFAULT NULL,
  `coupon` varchar(24) DEFAULT NULL,
  `q_budget` varchar(60) DEFAULT NULL,
  `q_when` varchar(10) DEFAULT NULL,
  `referred_by` int(10) unsigned DEFAULT NULL,
  `pipeline` varchar(20) NOT NULL DEFAULT 'sales',
  `custom` text DEFAULT NULL,
  `unsub` tinyint(1) NOT NULL DEFAULT 0,
  `no_answer` smallint(5) unsigned NOT NULL DEFAULT 0,
  `pinned` tinyint(1) NOT NULL DEFAULT 0,
  `ad_campaign` varchar(64) DEFAULT NULL,
  `next_notified` datetime DEFAULT NULL,
  `phones` text DEFAULT NULL,
  `emails` text DEFAULT NULL,
  `job_prev` varchar(255) DEFAULT NULL,
  `job_change_at` datetime DEFAULT NULL,
  `job_checked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_stage` (`workspace_id`,`stage`),
  KEY `ws_ext` (`workspace_id`,`ext_id`),
  KEY `ws_email` (`workspace_id`,`email`),
  KEY `ws_phone` (`workspace_id`,`phone`),
  KEY `ws_next` (`workspace_id`,`next_at`),
  KEY `ws_adc` (`workspace_id`,`ad_campaign`),
  KEY `ws_ref` (`workspace_id`,`referred_by`),
  KEY `ws_link` (`workspace_id`,`link_code`),
  KEY `ws_created` (`workspace_id`,`created_at`),
  KEY `ws_owner` (`workspace_id`,`owner_id`),
  KEY `ws_company` (`workspace_id`,`company_id`),
  KEY `jc` (`workspace_id`,`job_checked_at`),
  CONSTRAINT `crm_leads_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `mcp_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(120) NOT NULL DEFAULT '',
  `token_hash` char(64) NOT NULL,
  `scopes` varchar(190) NOT NULL DEFAULT 'read',
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_hash` (`token_hash`),
  KEY `ws` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `competitor_social` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `competitor_id` int(10) unsigned NOT NULL,
  `platform` varchar(20) NOT NULL,
  `handle` varchar(190) NOT NULL,
  `url` varchar(500) NOT NULL,
  `name` varchar(190) DEFAULT NULL,
  `followers` int(10) unsigned DEFAULT NULL,
  `following` int(10) unsigned DEFAULT NULL,
  `posts_count` int(10) unsigned DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `avatar` varchar(500) DEFAULT NULL,
  `last_check` datetime DEFAULT NULL,
  `last_ok` tinyint(1) NOT NULL DEFAULT 0,
  `err` varchar(300) DEFAULT NULL,
  `ext_url` varchar(500) DEFAULT NULL,
  `comments_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `comp_plat` (`competitor_id`,`platform`),
  KEY `ws` (`workspace_id`),
  CONSTRAINT `competitor_social_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `post_ab` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `a_id` varchar(64) NOT NULL,
  `b_id` varchar(64) NOT NULL,
  `a_text` varchar(500) NOT NULL,
  `b_text` varchar(500) NOT NULL,
  `gap_hours` smallint(5) unsigned NOT NULL DEFAULT 24,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `saved_replies` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `shortcut` varchar(40) NOT NULL,
  `body` text NOT NULL,
  `uses` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`),
  CONSTRAINT `saved_replies_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_plans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `steps` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `agent_tasks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `token_id` int(10) unsigned DEFAULT NULL,
  `goal` varchar(1000) NOT NULL DEFAULT '',
  `status` enum('open','running','waiting','done','failed','canceled') NOT NULL DEFAULT 'open',
  `autonomous` tinyint(1) NOT NULL DEFAULT 1,
  `context` mediumtext DEFAULT NULL,
  `result` mediumtext DEFAULT NULL,
  `error` varchar(600) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `closed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_status` (`workspace_id`,`status`),
  CONSTRAINT `agent_tasks_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `competitor_landing` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `competitor_id` int(10) unsigned NOT NULL,
  `url` varchar(700) NOT NULL,
  `url_hash` char(32) NOT NULL,
  `title` varchar(300) DEFAULT NULL,
  `h1` varchar(300) DEFAULT NULL,
  `descr` varchar(500) DEFAULT NULL,
  `prices` varchar(500) DEFAULT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT 0,
  `fetched_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `comp_url` (`competitor_id`,`url_hash`),
  CONSTRAINT `competitor_landing_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_links` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `code` varchar(16) NOT NULL,
  `url` varchar(600) NOT NULL,
  `label` varchar(160) DEFAULT NULL,
  `clicks` int(10) unsigned NOT NULL DEFAULT 0,
  `last_click` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `ws` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `kb_chunks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `file_id` int(10) unsigned NOT NULL,
  `seq` int(10) unsigned NOT NULL,
  `body` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_file` (`workspace_id`,`file_id`,`seq`),
  FULLTEXT KEY `ft_body` (`body`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_pages` (
  `competitor_id` int(10) unsigned NOT NULL,
  `url_hash` char(32) NOT NULL,
  `url` varchar(700) NOT NULL,
  `lastmod` date DEFAULT NULL,
  `first_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `http` smallint(5) unsigned DEFAULT NULL,
  `title` varchar(320) DEFAULT NULL,
  `descr` varchar(400) DEFAULT NULL,
  `h1n` smallint(5) unsigned DEFAULT NULL,
  `words` mediumint(8) unsigned DEFAULT NULL,
  `score` tinyint(3) unsigned DEFAULT NULL,
  `noindex` tinyint(1) DEFAULT NULL,
  `canon` varchar(400) DEFAULT NULL,
  `aud` mediumtext DEFAULT NULL,
  `audited_at` datetime DEFAULT NULL,
  PRIMARY KEY (`competitor_id`,`url_hash`),
  KEY `comp_seen` (`competitor_id`,`first_seen`),
  KEY `comp_audit` (`competitor_id`,`audited_at`),
  CONSTRAINT `competitor_pages_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `msg_campaign_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `campaign_id` int(10) unsigned NOT NULL,
  `conv_id` varchar(120) NOT NULL,
  `account_id` varchar(120) NOT NULL,
  `name` varchar(190) NOT NULL DEFAULT '',
  `platform` varchar(30) NOT NULL DEFAULT '',
  `last_text` varchar(400) NOT NULL DEFAULT '',
  `status` varchar(10) NOT NULL DEFAULT 'queued',
  `error` varchar(255) NOT NULL DEFAULT '',
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `camp_status` (`campaign_id`,`status`),
  CONSTRAINT `msg_campaign_items_ibfk_1` FOREIGN KEY (`campaign_id`) REFERENCES `msg_campaigns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `kb_sections` (
  `workspace_id` int(10) unsigned NOT NULL,
  `section` varchar(30) NOT NULL,
  `data` mediumtext NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`workspace_id`,`section`),
  CONSTRAINT `kb_sections_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_notifs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `lead_id` int(10) unsigned DEFAULT NULL,
  `kind` varchar(20) NOT NULL,
  `body` varchar(300) NOT NULL,
  `seen` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_user` (`workspace_id`,`user_id`,`seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tender_marks` (
  `workspace_id` int(10) unsigned NOT NULL,
  `tender_id` int(10) unsigned NOT NULL,
  `status` varchar(12) NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `lead_id` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`workspace_id`,`tender_id`),
  KEY `ws_st` (`workspace_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_ads` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `competitor_id` int(10) unsigned NOT NULL,
  `ext_id` varchar(64) NOT NULL,
  `page_name` varchar(190) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `started` date DEFAULT NULL,
  `ended` date DEFAULT NULL,
  `platforms` varchar(190) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `title` varchar(300) DEFAULT NULL,
  `cta` varchar(80) DEFAULT NULL,
  `link` varchar(700) DEFAULT NULL,
  `format` varchar(20) DEFAULT NULL,
  `thumb` varchar(700) DEFAULT NULL,
  `variants` smallint(5) unsigned NOT NULL DEFAULT 1,
  `first_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `last_seen` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `comp_ext` (`competitor_id`,`ext_id`),
  KEY `comp_act` (`competitor_id`,`active`),
  CONSTRAINT `competitor_ads_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `post_notes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `post_id` varchar(64) NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_post` (`workspace_id`,`post_id`),
  CONSTRAINT `post_notes_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `report_goals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `month` char(7) NOT NULL,
  `metric` varchar(30) NOT NULL,
  `target` double NOT NULL DEFAULT 0,
  `achieved` double DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_month_metric` (`workspace_id`,`month`,`metric`),
  CONSTRAINT `report_goals_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_reviews` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `place_row` int(10) unsigned NOT NULL,
  `ext_id` varchar(190) NOT NULL,
  `stars` tinyint(3) unsigned DEFAULT NULL,
  `text` text DEFAULT NULL,
  `author` varchar(190) DEFAULT NULL,
  `at` datetime DEFAULT NULL,
  `reply` text DEFAULT NULL,
  `reply_at` datetime DEFAULT NULL,
  `first_seen` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `place_ext` (`place_row`,`ext_id`),
  KEY `place_at` (`place_row`,`at`),
  CONSTRAINT `competitor_reviews_ibfk_1` FOREIGN KEY (`place_row`) REFERENCES `competitor_places` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `media_files` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `folder` varchar(120) NOT NULL DEFAULT '',
  `name` varchar(255) NOT NULL,
  `mime` varchar(100) NOT NULL,
  `size` int(10) unsigned NOT NULL DEFAULT 0,
  `width` int(10) unsigned DEFAULT NULL,
  `height` int(10) unsigned DEFAULT NULL,
  `path` varchar(255) NOT NULL,
  `public_url` varchar(1000) DEFAULT NULL,
  `tags` varchar(500) DEFAULT NULL,
  `uploaded_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `sha1` char(40) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `starred` tinyint(1) NOT NULL DEFAULT 0,
  `ai_desc` varchar(500) DEFAULT NULL,
  `ai_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_folder` (`workspace_id`,`folder`),
  KEY `ws_created` (`workspace_id`,`created_at`),
  KEY `ws_sha` (`workspace_id`,`sha1`),
  KEY `ws_deleted` (`workspace_id`,`deleted_at`),
  CONSTRAINT `media_files_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitors` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `url` varchar(500) NOT NULL,
  `links` text DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `snap` mediumtext DEFAULT NULL,
  `last_check` datetime DEFAULT NULL,
  `last_ok` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ads_check` datetime DEFAULT NULL,
  `maps` text DEFAULT NULL,
  `is_self` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`,`last_check`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `alerts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `rule` varchar(30) NOT NULL,
  `fingerprint` varchar(190) NOT NULL,
  `data` text DEFAULT NULL,
  `seen` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_fp` (`workspace_id`,`fingerprint`),
  KEY `ws_seen` (`workspace_id`,`seen`),
  CONSTRAINT `alerts_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ai_labels` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `item_key` varchar(120) NOT NULL,
  `category` varchar(20) NOT NULL DEFAULT '',
  `sentiment` varchar(20) NOT NULL DEFAULT '',
  `urgency` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `intent` tinyint(1) NOT NULL DEFAULT 0,
  `summary` varchar(255) NOT NULL DEFAULT '',
  `src_hash` char(32) NOT NULL DEFAULT '',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_item` (`workspace_id`,`item_key`),
  CONSTRAINT `ai_labels_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `password_resets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_trash` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `data` longtext NOT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_time` (`workspace_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_plan_runs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned NOT NULL,
  `plan_id` int(10) unsigned NOT NULL,
  `step` smallint(5) unsigned NOT NULL DEFAULT 0,
  `state` varchar(10) NOT NULL DEFAULT 'wait',
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `due_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_error` varchar(255) DEFAULT NULL,
  `last_seen_in` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_due` (`workspace_id`,`state`,`due_at`),
  KEY `ws_lead` (`workspace_id`,`lead_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ai_usage` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `task` varchar(40) NOT NULL,
  `provider` varchar(20) NOT NULL,
  `model` varchar(160) NOT NULL,
  `tokens_in` int(10) unsigned NOT NULL DEFAULT 0,
  `tokens_out` int(10) unsigned NOT NULL DEFAULT 0,
  `cost` decimal(12,6) DEFAULT NULL,
  `ok` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ref` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_time` (`workspace_id`,`created_at`),
  KEY `idx_ref` (`ref`),
  CONSTRAINT `ai_usage_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tenders` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `src` varchar(20) NOT NULL DEFAULT 'etimad',
  `ext_id` bigint(20) unsigned NOT NULL,
  `ref` varchar(40) DEFAULT NULL,
  `id_str` varchar(80) DEFAULT NULL,
  `name` varchar(500) NOT NULL,
  `agency` varchar(255) DEFAULT NULL,
  `branch` varchar(255) DEFAULT NULL,
  `type` varchar(80) DEFAULT NULL,
  `activity` varchar(255) DEFAULT NULL,
  `booklet` decimal(12,2) DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `inquiry_at` datetime DEFAULT NULL,
  `deadline` datetime DEFAULT NULL,
  `first_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `last_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `region` varchar(120) DEFAULT NULL,
  `country` char(2) NOT NULL DEFAULT 'SA',
  `url` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `src_ext` (`src`,`ext_id`),
  KEY `dl` (`deadline`),
  KEY `fs` (`first_seen`),
  KEY `rg` (`region`),
  KEY `co` (`country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `conv_meta` (
  `workspace_id` int(10) unsigned NOT NULL,
  `conv_id` varchar(120) NOT NULL,
  `assignee_id` int(10) unsigned DEFAULT NULL,
  `state` varchar(12) NOT NULL DEFAULT 'open',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`workspace_id`,`conv_id`),
  KEY `ws_assignee` (`workspace_id`,`assignee_id`),
  CONSTRAINT `conv_meta_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `connectors` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `provider` varchar(50) NOT NULL,
  `credentials` text NOT NULL,
  `settings` text DEFAULT NULL,
  `info` varchar(255) DEFAULT NULL,
  `checked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `label` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_provider` (`workspace_id`,`provider`),
  CONSTRAINT `connectors_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `post_tags` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `post_id` varchar(64) NOT NULL,
  `tag` varchar(40) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_post_tag` (`workspace_id`,`post_id`,`tag`),
  KEY `ws_tag` (`workspace_id`,`tag`),
  CONSTRAINT `post_tags_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `cp_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `plan_id` int(10) unsigned NOT NULL,
  `workspace_id` int(10) unsigned NOT NULL,
  `seq` smallint(5) unsigned NOT NULL,
  `topic` text DEFAULT NULL,
  `linkedin` text DEFAULT NULL,
  `x` varchar(600) DEFAULT NULL,
  `headline` varchar(120) DEFAULT NULL,
  `image_prompt` text DEFAULT NULL,
  `video_prompt` text DEFAULT NULL,
  `carousel` text DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'pending',
  `media_id` int(10) unsigned DEFAULT NULL,
  `post_id` varchar(64) DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `pub_error` varchar(300) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `humanized` tinyint(1) NOT NULL DEFAULT 0,
  `media_ids` text DEFAULT NULL,
  `fix_tries` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `fmt` varchar(10) DEFAULT NULL,
  `media_raw` text DEFAULT NULL,
  `logo` text DEFAULT NULL,
  `txt_opts` text DEFAULT NULL,
  `design_doc` mediumtext DEFAULT NULL,
  `design_doc_hist` mediumtext DEFAULT NULL,
  `refs` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `plan_seq` (`plan_id`,`seq`),
  KEY `ws_st` (`workspace_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_place_days` (
  `place_row` int(10) unsigned NOT NULL,
  `day` date NOT NULL,
  `rating` decimal(2,1) DEFAULT NULL,
  `reviews_count` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`place_row`,`day`),
  CONSTRAINT `competitor_place_days_ibfk_1` FOREIGN KEY (`place_row`) REFERENCES `competitor_places` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `migrations` (
  `name` varchar(100) NOT NULL,
  `ran_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `post_coupons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `code` varchar(24) NOT NULL,
  `label` varchar(160) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_code` (`workspace_id`,`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `kb_crawls` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `root` varchar(500) NOT NULL,
  `host` varchar(255) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'running',
  `found` int(10) unsigned NOT NULL DEFAULT 0,
  `done` int(10) unsigned NOT NULL DEFAULT 0,
  `failed` int(10) unsigned NOT NULL DEFAULT 0,
  `meta` text DEFAULT NULL,
  `acc` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `chars` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `ws_status` (`workspace_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `settings` (
  `name` varchar(100) NOT NULL,
  `value` text DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `designs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `w` smallint(5) unsigned NOT NULL,
  `h` smallint(5) unsigned NOT NULL,
  `pages` smallint(5) unsigned NOT NULL DEFAULT 1,
  `data` mediumtext NOT NULL,
  `thumb` mediumtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_upd` (`workspace_id`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `bulk_dedup` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `dkey` char(40) NOT NULL,
  `post_id` varchar(64) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_dkey` (`workspace_id`,`dkey`),
  CONSTRAINT `bulk_dedup_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `report_schedules` (
  `workspace_id` int(10) unsigned NOT NULL,
  `recipients` text DEFAULT NULL,
  `frequency` varchar(10) NOT NULL DEFAULT 'off',
  `lang` varchar(5) NOT NULL DEFAULT 'en',
  `last_sent` datetime DEFAULT NULL,
  `last_result` varchar(255) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`workspace_id`),
  CONSTRAINT `report_schedules_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `campaigns` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `name` varchar(190) NOT NULL,
  `service` varchar(190) NOT NULL DEFAULT '',
  `start_at` date DEFAULT NULL,
  `end_at` date DEFAULT NULL,
  `lp_slug` varchar(60) NOT NULL DEFAULT '',
  `coupon` varchar(24) DEFAULT NULL,
  `codes` text DEFAULT NULL,
  `post_ids` text DEFAULT NULL,
  `mode` varchar(10) NOT NULL DEFAULT 'draft',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `workspace_users` (
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'editor',
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `invited_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`workspace_id`,`user_id`),
  KEY `user_id` (`user_id`,`status`),
  CONSTRAINT `workspace_users_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE,
  CONSTRAINT `workspace_users_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `workspaces` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `timezone` varchar(64) NOT NULL DEFAULT 'Africa/Cairo',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `disabled_modules` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `approval_status` varchar(20) NOT NULL DEFAULT 'approved',
  `sub_status` varchar(20) NOT NULL DEFAULT 'active',
  `plan` varchar(40) NOT NULL DEFAULT '',
  `legacy` tinyint(1) NOT NULL DEFAULT 0,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `reject_reason` varchar(400) DEFAULT NULL,
  `sub_start` date DEFAULT NULL,
  `sub_end` date DEFAULT NULL,
  `payment_verified` tinyint(1) NOT NULL DEFAULT 0,
  `admin_override` tinyint(1) NOT NULL DEFAULT 0,
  `request_meta` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_approval` (`approval_status`),
  KEY `idx_sub` (`sub_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `gcc_awards` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `src` varchar(20) NOT NULL DEFAULT 'gcc',
  `ext_id` bigint(20) unsigned NOT NULL,
  `country` char(2) NOT NULL DEFAULT '',
  `title` varchar(600) NOT NULL,
  `client` varchar(400) DEFAULT NULL,
  `winner` varchar(600) DEFAULT NULL,
  `sector` varchar(160) DEFAULT NULL,
  `value_text` varchar(300) DEFAULT NULL,
  `awarded_at` datetime DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `url` varchar(600) DEFAULT NULL,
  `first_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `last_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `detail` mediumtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `src_ext` (`src`,`ext_id`),
  KEY `co` (`country`),
  KEY `aw` (`awarded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_saved` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `competitor_id` int(10) unsigned NOT NULL,
  `kind` varchar(10) NOT NULL,
  `ref_id` int(10) unsigned NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_ref` (`workspace_id`,`kind`,`ref_id`),
  KEY `competitor_id` (`competitor_id`),
  CONSTRAINT `competitor_saved_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `activity_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `workspace_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`),
  KEY `user_id` (`user_id`),
  KEY `workspace_id` (`workspace_id`),
  KEY `action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_form_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `ip` varchar(45) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_ip` (`workspace_id`,`ip`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `sms_gate_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `direction` enum('in','out') NOT NULL,
  `phone` varchar(32) NOT NULL,
  `body` text NOT NULL,
  `ext_id` varchar(64) DEFAULT NULL,
  `state` varchar(20) NOT NULL DEFAULT '',
  `error` varchar(255) DEFAULT NULL,
  `sim` tinyint(3) unsigned DEFAULT NULL,
  `sent_by` int(10) unsigned DEFAULT NULL,
  `seen` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_phone` (`workspace_id`,`phone`,`id`),
  KEY `ws_ext` (`workspace_id`,`ext_id`),
  CONSTRAINT `sms_gate_messages_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `mcp_actions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `token_id` int(10) unsigned DEFAULT NULL,
  `type` varchar(40) NOT NULL,
  `summary` varchar(400) NOT NULL DEFAULT '',
  `payload` mediumtext DEFAULT NULL,
  `status` enum('pending','approved','rejected','done','failed') NOT NULL DEFAULT 'pending',
  `result` varchar(600) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_status` (`workspace_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `media_shares` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `token` char(40) NOT NULL,
  `folder` varchar(120) NOT NULL DEFAULT '',
  `expires_at` datetime DEFAULT NULL,
  `allow_download` tinyint(1) NOT NULL DEFAULT 1,
  `views` int(10) unsigned NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `tok` (`token`),
  KEY `ws` (`workspace_id`),
  CONSTRAINT `media_shares_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_bookings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned DEFAULT NULL,
  `start_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reminded_24` tinyint(1) NOT NULL DEFAULT 0,
  `reminded_1` tinyint(1) NOT NULL DEFAULT 0,
  `len` smallint(5) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_start` (`workspace_id`,`start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `kb_crawl_urls` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `crawl_id` int(10) unsigned NOT NULL,
  `h` char(40) NOT NULL,
  `url` varchar(2000) NOT NULL,
  `st` tinyint(4) NOT NULL DEFAULT 0,
  `chars` int(10) unsigned NOT NULL DEFAULT 0,
  `title` varchar(255) DEFAULT NULL,
  `txt` mediumblob DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crawl_h` (`crawl_id`,`h`),
  KEY `crawl_st` (`crawl_id`,`st`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_companies` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `ext_id` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL,
  `domain` varchar(255) DEFAULT NULL,
  `industry` varchar(160) DEFAULT NULL,
  `employees` int(10) unsigned DEFAULT NULL,
  `city` varchar(120) DEFAULT NULL,
  `country` varchar(120) DEFAULT NULL,
  `logo` varchar(500) DEFAULT NULL,
  `linkedin` varchar(500) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `people` text DEFAULT NULL,
  `people_at` datetime DEFAULT NULL,
  `first_batch` int(10) unsigned NOT NULL DEFAULT 0,
  `last_batch` int(10) unsigned NOT NULL DEFAULT 0,
  `hidden` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `source` varchar(12) DEFAULT NULL,
  `enriched_at` datetime DEFAULT NULL,
  `about` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_ext` (`workspace_id`,`ext_id`),
  KEY `ws_batch` (`workspace_id`,`last_batch`),
  KEY `ws_src` (`workspace_id`,`source`),
  CONSTRAINT `crm_companies_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `cp_jobs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `plan_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `workspace_id` int(10) unsigned NOT NULL,
  `kind` varchar(10) NOT NULL,
  `slide` tinyint(3) unsigned DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'queued',
  `ext_id` varchar(120) DEFAULT NULL,
  `result` text DEFAULT NULL,
  `error` varchar(300) DEFAULT NULL,
  `tries` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `plan_st` (`plan_id`,`status`),
  KEY `item_kind` (`item_id`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `tender_awards` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `ukey` char(40) NOT NULL,
  `ref` varchar(40) DEFAULT NULL,
  `tender_name` varchar(500) NOT NULL,
  `agency` varchar(255) DEFAULT NULL,
  `branch` varchar(255) DEFAULT NULL,
  `activity` varchar(255) DEFAULT NULL,
  `ttype` varchar(80) DEFAULT NULL,
  `url` varchar(600) DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `winner` varchar(255) NOT NULL,
  `award_sar` decimal(16,2) NOT NULL DEFAULT 0.00,
  `total_sar` decimal(16,2) NOT NULL DEFAULT 0.00,
  `award_type` varchar(40) DEFAULT NULL,
  `bidders` text DEFAULT NULL,
  `bidder_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `actor` varchar(80) DEFAULT NULL,
  `kw` varchar(120) DEFAULT NULL,
  `contact` text DEFAULT NULL,
  `lead_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ws_key` (`workspace_id`,`ukey`),
  KEY `ws_pub` (`workspace_id`,`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_site_days` (
  `competitor_id` int(10) unsigned NOT NULL,
  `day` date NOT NULL,
  `ok` tinyint(1) NOT NULL,
  `ms` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`competitor_id`,`day`),
  CONSTRAINT `competitor_site_days_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_visits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned NOT NULL,
  `url` varchar(500) NOT NULL,
  `hot` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_lead` (`workspace_id`,`lead_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_mails` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `token` char(32) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `opens` int(10) unsigned NOT NULL DEFAULT 0,
  `clicks` int(10) unsigned NOT NULL DEFAULT 0,
  `opened_at` datetime DEFAULT NULL,
  `clicked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `tok` (`token`),
  KEY `ws_lead` (`workspace_id`,`lead_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_reveals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `person_ext_id` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_user_day` (`workspace_id`,`user_id`,`created_at`),
  CONSTRAINT `crm_reveals_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `cp_plans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `goal` text NOT NULL,
  `cnt` smallint(5) unsigned NOT NULL DEFAULT 10,
  `opts` text DEFAULT NULL,
  `refs` text DEFAULT NULL,
  `visual` text DEFAULT NULL,
  `stage` varchar(12) NOT NULL DEFAULT 'outline',
  `status` varchar(12) NOT NULL DEFAULT 'generating',
  `error` varchar(500) DEFAULT NULL,
  `fails` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `log` mediumtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_st` (`workspace_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ip` (`ip`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_events` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `competitor_id` int(10) unsigned NOT NULL,
  `kind` varchar(20) NOT NULL,
  `title` varchar(255) NOT NULL,
  `detail` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`,`id`),
  KEY `comp` (`competitor_id`,`id`),
  CONSTRAINT `competitor_events_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_deals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned NOT NULL,
  `owner_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(190) NOT NULL,
  `value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status` varchar(10) NOT NULL DEFAULT 'open',
  `close_at` date DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_lead` (`workspace_id`,`lead_id`),
  KEY `ws_status` (`workspace_id`,`status`,`closed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'editor',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `last_login_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `agent_task_steps` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `task_id` int(10) unsigned NOT NULL,
  `seq` int(10) unsigned NOT NULL,
  `action` varchar(60) NOT NULL,
  `args` mediumtext DEFAULT NULL,
  `note` varchar(400) NOT NULL DEFAULT '',
  `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','running','done','failed','skipped','waiting','approved') NOT NULL DEFAULT 'pending',
  `is_error` tinyint(1) NOT NULL DEFAULT 0,
  `result` mediumtext DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `done_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_seq` (`task_id`,`seq`),
  CONSTRAINT `agent_task_steps_ibfk_1` FOREIGN KEY (`task_id`) REFERENCES `agent_tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `competitor_site` (
  `competitor_id` int(10) unsigned NOT NULL,
  `tech` text DEFAULT NULL,
  `pay` text DEFAULT NULL,
  `codes` text DEFAULT NULL,
  `seo` text DEFAULT NULL,
  `psi` text DEFAULT NULL,
  `psi_at` datetime DEFAULT NULL,
  `domain` text DEFAULT NULL,
  `domain_at` datetime DEFAULT NULL,
  `pages_n` int(10) unsigned DEFAULT NULL,
  `sitemap_at` datetime DEFAULT NULL,
  `checked_at` datetime DEFAULT NULL,
  `b2b` mediumtext DEFAULT NULL,
  `b2b_at` datetime DEFAULT NULL,
  `seo_crawl` mediumtext DEFAULT NULL,
  `seo_crawl_at` datetime DEFAULT NULL,
  `robots` text DEFAULT NULL,
  PRIMARY KEY (`competitor_id`),
  CONSTRAINT `competitor_site_ibfk_1` FOREIGN KEY (`competitor_id`) REFERENCES `competitors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `competitor_posts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `social_id` int(10) unsigned NOT NULL,
  `ext_id` varchar(120) NOT NULL,
  `url` varchar(500) DEFAULT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'image',
  `caption` text DEFAULT NULL,
  `thumb` varchar(700) DEFAULT NULL,
  `hashtags` text DEFAULT NULL,
  `mentions` text DEFAULT NULL,
  `likes` int(10) unsigned DEFAULT NULL,
  `comments` int(10) unsigned DEFAULT NULL,
  `views` int(10) unsigned DEFAULT NULL,
  `shares` int(10) unsigned DEFAULT NULL,
  `paid` tinyint(1) NOT NULL DEFAULT 0,
  `posted_at` datetime DEFAULT NULL,
  `first_seen` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  `views7` int(10) unsigned DEFAULT NULL,
  `music` varchar(190) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `soc_ext` (`social_id`,`ext_id`),
  KEY `soc_time` (`social_id`,`posted_at`),
  CONSTRAINT `competitor_posts_ibfk_1` FOREIGN KEY (`social_id`) REFERENCES `competitor_social` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `crm_acts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `lead_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `kind` varchar(20) NOT NULL,
  `body` varchar(2000) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_lead` (`workspace_id`,`lead_id`,`id`),
  KEY `ws_created` (`workspace_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `msg_campaigns` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `personalize` tinyint(1) NOT NULL DEFAULT 0,
  `per_minute` smallint(5) unsigned NOT NULL DEFAULT 20,
  `status` varchar(12) NOT NULL DEFAULT 'running',
  `total` int(10) unsigned NOT NULL DEFAULT 0,
  `sent` int(10) unsigned NOT NULL DEFAULT 0,
  `failed` int(10) unsigned NOT NULL DEFAULT 0,
  `skipped` int(10) unsigned NOT NULL DEFAULT 0,
  `last_tick` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ws_status` (`workspace_id`,`status`),
  CONSTRAINT `msg_campaigns_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `kb_files` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `name` varchar(190) NOT NULL,
  `mime` varchar(100) NOT NULL DEFAULT '',
  `size` int(10) unsigned NOT NULL DEFAULT 0,
  `method` varchar(30) NOT NULL DEFAULT '',
  `content` mediumtext NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `read_state` varchar(12) DEFAULT NULL,
  `read_fp` varchar(160) DEFAULT NULL,
  `read_done` int(10) unsigned NOT NULL DEFAULT 0,
  `read_total` int(10) unsigned NOT NULL DEFAULT 0,
  `chars` bigint(20) unsigned NOT NULL DEFAULT 0,
  `chunked` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `ws` (`workspace_id`),
  CONSTRAINT `kb_files_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `workspace_invites` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `token` char(48) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'editor',
  `created_by` int(10) unsigned DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `email` (`email`),
  KEY `workspace_id` (`workspace_id`),
  CONSTRAINT `workspace_invites_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `conv_notes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` int(10) unsigned NOT NULL,
  `conv_id` varchar(120) NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ws_conv` (`workspace_id`,`conv_id`),
  CONSTRAINT `conv_notes_ibfk_1` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT IGNORE INTO `migrations` VALUES ('001_initial','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('002_workspaces','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('003_connectors','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('004_workspace_modules','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('005_admin','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('006_multi_connections','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('007_roles','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('008_reports','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('009_post_tags','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('010_ai_usage','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('011_ai_labels','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('012_knowledge_base','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('013_campaigns','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('014_inbox_team','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('015_lead_pipeline','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('016_ad_builder','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('017_media_library','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('018_media_hash','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('019_media_trash_star','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('020_media_share_usage','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('021_media_ai','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('022_sms_gate','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('023_crm','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('024_post_notes','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('025_crm_acts','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('026_crm_social','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('027_crm_apollo_plus','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('028_crm_form','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('029_crm_plans','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('030_crm_mails','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('031_crm_deals','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('032_crm_bookings','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('033_crm_visits','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('034_post_links','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('035_crm_notifs','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('036_crm_more','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('037_post_approvals','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('038_post_evergreen','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('039_post_ab','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('040_engage','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('041_capture','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('042_crm_custom','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('043_crm_tasks','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('044_ad_campaign','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('045_campaigns','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('046_competitors','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('047_tenders','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('048_target_source','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('049_target_enrich','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('050_followup_notify','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('051_designs','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('052_multi_contact','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('053_comp_social','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('054_comp_social2','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('055_comp_ads','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('056_comp_site','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('057_comp_maps','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('058_comp_compare','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('059_plans_removed','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('060_comp_b2b','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('061_perf_indexes','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('062_perf_company','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('063_media_en_folders','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('064_password_resets','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('065_booking_len','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('066_crm_trash','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('067_kb_crawl','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('068_kb_crawl_text','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('069_kb_big_files','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('070_tender_awards','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('071_content_plans','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('072_cp_humanized','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('073_cp_media_ids','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('074_cp_log','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('075_cp_fix','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('076_cp_jobs','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('077_cp_item_logo','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('078_mcp_tokens','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('079_mcp_actions','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('080_ws_approval','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('081_cp_item_txt','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('081_tender_region','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('082_cp_item_design_doc','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('082_crm_jobchange','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('083_agent_tasks','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('083_ai_usage_ref','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('084_bulk_dedup','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('084_cp_item_doc_hist','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('085_cp_item_refs','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('085_seo_crawl','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('090_tender_country','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('091_gcc_awards','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('091_tender_url','2026-12-13 11:16:42');
INSERT IGNORE INTO `migrations` VALUES ('092_drop_demo','2026-12-13 11:16:42');
INSERT IGNORE INTO settings (name, value) VALUES ('app_version', '3.701.61');
SET FOREIGN_KEY_CHECKS=1;
