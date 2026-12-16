<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Media_Form_Move — move selected items to a library folder (TIGER-581).
 *
 * The input contract plus the media write CSRF token. `media_ids` arrives as an array, so it carries no
 * filters (AGENTS.md: no StringTrim on an array param); the folder is normalised by the service
 * (Tiger_Model_Media::normalizeFolder), which owns that error, and ownership of each id is the service's.
 *
 * @api
 */
class Media_Form_Move extends Media_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [$this->_field('media_ids'), $this->_field('folder')];
    }
}
