<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Media_Form_Upload — store an uploaded file (or unpack an uploaded zip) in the library (TIGER-581).
 *
 * The input contract plus the CSRF token: an upload writes bytes and a row, so a session caller carries
 * the media write token like every other media write (a Bearer caller is exempt, as everywhere). The
 * file itself rides in `$_FILES`, not here. `folder` is normalised by the service
 * (Tiger_Model_Media::normalizeFolder), which owns the error, so it has no validator here.
 *
 * @api
 */
class Media_Form_Upload extends Media_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [$this->_field('visibility'), $this->_field('folder'), $this->_field('expand')];
    }
}
