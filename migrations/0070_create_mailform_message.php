<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Migration 0070 — the `mailform_message` store (mailform module, TIGER-583).
 *
 * One row per message a visitor sends through a site's contact form. The message is STORED before it is
 * emailed, so a mail outage never loses it: `mail_status` records whether it reached the site's inbox
 * (`sent`) or not (`failed`), and the admin inbox shows both. `status` is the owner's own triage
 * (`new` → `handled`). `form` names which form it came from when a site places more than one.
 *
 * `org_id` is the SITE the message was sent to (a guest has no org of their own). `ip` + `created_at`
 * back the per-address flood guard.
 */
return [
    'up' => [
        "CREATE TABLE IF NOT EXISTS `mailform_message` (
            `mailform_message_id` CHAR(36)     NOT NULL,
            `org_id`         CHAR(36)     NOT NULL DEFAULT '',
            `form`           VARCHAR(64)  NOT NULL DEFAULT 'contact',
            `name`           VARCHAR(191) NOT NULL,
            `email`          VARCHAR(191) NOT NULL,
            `subject`        VARCHAR(191)     NULL,
            `message`        TEXT         NOT NULL,
            `subscribed`     TINYINT(1)   NOT NULL DEFAULT 0,
            `mail_status`    VARCHAR(16)  NOT NULL DEFAULT 'pending',
            `mail_error`     VARCHAR(255)     NULL,
            `user_id`        CHAR(36)         NULL,
            `ip`             VARCHAR(45)      NULL,
            `user_agent`     VARCHAR(255)     NULL,
            `status`         VARCHAR(16)  NOT NULL DEFAULT 'new',
            `deleted`        TINYINT(1)   NOT NULL DEFAULT 0,
            `created_by`     CHAR(36)         NULL,
            `updated_by`     CHAR(36)         NULL,
            `created_at`     DATETIME     NOT NULL,
            `updated_at`     DATETIME         NULL,
            PRIMARY KEY (`mailform_message_id`),
            KEY `idx_mailform_inbox`  (`org_id`, `deleted`, `status`, `created_at`),
            KEY `idx_mailform_recent` (`ip`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
    'down' => [
        "DROP TABLE IF EXISTS `mailform_message`",
    ],
];
