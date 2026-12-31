<?php

/**
 * @file
 *          This file is part of the PdfParser library.
 *
 * @author  Sébastien MALOT <sebastien@malot.fr>
 *
 * @date    2017-01-03
 *
 * @license LGPLv3
 *
 * @url     <https://github.com/smalot/pdfparser>
 *
 *  PdfParser is a pdf library written in PHP, extraction oriented.
 *  Copyright (C) 2017 - Sébastien MALOT <sebastien@malot.fr>
 *
 *  This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Lesser General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with this program.
 *  If not, see <http://www.pdfparser.org/sites/default/LICENSE.txt>.
 */

namespace Smalot\PdfParser\XObject;

use Smalot\PdfParser\Header;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\PDFObject;

/**
 * Class Form
 */
class Form extends Page
{
    private static $formReads = 0;

    public function getText(?Page $page = null): string
    {
        $header = new Header([], $this->document);
        $contents = new PDFObject($this->document, $header, $this->content, $this->config);

        // Local change: keep the open forms on the stack and limit how many are read.
        $depth = \count(self::$recursionStack);
        if ($depth > 200 || ++self::$formReads > 5000) {
            return '';
        }
        self::$recursionStack[] = $this->getUniqueId();
        try {
            return $contents->getText($this);
        } finally {
            array_splice(self::$recursionStack, $depth);
        }
    }
}
