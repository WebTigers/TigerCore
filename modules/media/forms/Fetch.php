<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Media_Form_Fetch — download a file from a URL into the library (TIGER-579).
 *
 * The input contract plus the CSRF token: `fetchUrl` makes the server download and store a file, so a
 * session caller must carry the media write token (a Bearer caller is exempt, as everywhere). The URL
 * checks — scheme, port, public address, size — are the downloader's (`Tiger_Media_Fetch`), not a
 * validator here, because they are only true at fetch time (DNS can change). `urls` may arrive as an
 * array, so it has no filters (AGENTS.md: no StringTrim on an array param).
 *
 * @api
 */
class Media_Form_Fetch extends Media_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [
            $this->_field('url'), $this->_field('urls'), $this->_field('visibility'),
            $this->_field('folder'), $this->_field('expand'),
        ];
    }
}
