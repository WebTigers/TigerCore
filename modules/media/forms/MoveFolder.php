<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Media_Form_MoveFolder — move (or rename) a library folder with everything under it (TIGER-581).
 *
 * The input contract plus the media write CSRF token. Both paths are normalised by the service, which
 * owns the errors (an unusable path, the root as the source, a move onto itself).
 *
 * @api
 */
class Media_Form_MoveFolder extends Media_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [$this->_field('from'), $this->_field('to')];
    }
}
