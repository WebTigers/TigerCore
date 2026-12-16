<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Migration 0069 — `media.folder`: a library path for every item (TIGER-581).
 *
 * The directory part of where an item lives in the library (`assets/img`), '' = the root. The name
 * stays in `filename`. There is no folder table: a folder exists because rows carry it, the way an
 * object store treats key prefixes (Tiger_Model_Media::normalizeFolder is the one normaliser). Every
 * existing item lands in the root ('') — the default — so nothing about the current library changes.
 *
 * The index leads with org_id because every library read is org-scoped; `deleted` rides along for the
 * folder listing (Tiger_Model_Media::folders) and a folder-filtered grid.
 */
return [
    'up' => [
        "ALTER TABLE `media`
            ADD COLUMN `folder` VARCHAR(255) NOT NULL DEFAULT '' AFTER `filename`,
            ADD KEY `ix_media_folder` (`org_id`, `folder`, `deleted`)",
    ],
    'down' => [
        "ALTER TABLE `media` DROP KEY `ix_media_folder`, DROP COLUMN `folder`",
    ],
];
