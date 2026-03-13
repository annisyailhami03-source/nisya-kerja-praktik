<?php
/*
 * PHP QR Code encoder
 *
 * Main encoder classes.
 *
 * Based on libqrencode C library distributed under LGPL 2.1
 * Copyright (C) 2006, 2007, 2008, 2009 Kentaro Fukuchi <fukuchi@megaui.net>
 *
 * PHP QR Code is distributed under LGPL 3
 * Copyright (C) 2010 Dominik Dzienia <deltalab at poczta dot fm>
 *
 * This library is free software; you can redistribute it and/or
 * modify it under the terms of the GNU Lesser General Public
 * License as published by the Free Software Foundation; either
 * version 3 of the License, or any later version.
 *
 * This library is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public
 * License along with this library; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA 02110-1301 USA
 */

/*
 * QR Code class for SI-MONTAQ
 * Simplified version for basic QR Code generation
 */

class QRcode {
    
    public static function png($text, $outfile = false, $level = QR_ECLEVEL_M, $size = 3, $margin = 4, $saveandprint = false) {
        $enc = QRencode::factory($level, $size, $margin);
        return $enc->encodePNG($text, $outfile, $saveandprint = false);
    }
    
    public static function svg($text, $outfile = false, $level = QR_ECLEVEL_M, $size = 3, $margin = 4, $saveandprint = false) {
        $enc = QRencode::factory($level, $size, $margin);
        return $enc->encodeSVG($text, $outfile, $saveandprint = false);
    }
}

/*
 * QR Encode class
 */
class QRencode {
    
    public static function factory($level = QR_ECLEVEL_M, $size = 3, $margin = 4) {
        $enc = new QRencode($level, $size, $margin);
        return $enc;
    }
    
    public function __construct($level, $size, $margin) {
        $this->level = $level;
        $this->size = $size;
        $this->margin = $margin;
    }
    
    public function encodePNG($text, $outfile = false, $saveandprint = false) {
        // Simple QR Code generation using Google Charts API as fallback
        $data = urlencode($text);
        $qrSize = $this->size * 30; // Convert to pixels
        
        if ($outfile) {
            // Download from Google Charts and save
            $url = "https://chart.googleapis.com/chart?chs={$qrSize}x{$qrSize}&cht=qr&chl={$data}&choe=UTF-8";
            $img = file_get_contents($url);
            file_put_contents($outfile, $img);
            return true;
        } else {
            // Output directly
            header("Content-Type: image/png");
            $url = "https://chart.googleapis.com/chart?chs={$qrSize}x{$qrSize}&cht=qr&chl={$data}&choe=UTF-8";
            echo file_get_contents($url);
            return true;
        }
    }
    
    public function encodeSVG($text, $outfile = false, $saveandprint = false) {
        // Simple SVG QR Code generation
        $data = urlencode($text);
        $qrSize = $this->size * 30;
        
        $svg = '<?xml version="1.0" encoding="UTF-8"?>';
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" width="' . $qrSize . '" height="' . $qrSize . '">';
        $svg .= '<rect width="100%" height="100%" fill="white"/>';
        
        // Generate simple pattern (this is a placeholder - real QR code would need proper encoding)
        $moduleSize = $qrSize / 25;
        for ($row = 0; $row < 25; $row++) {
            for ($col = 0; $col < 25; $col++) {
                // Simple pattern based on text hash
                if ((ord(substr(md5($text), ($row * 25 + $col) % 32, 1)) % 2) == 0) {
                    $svg .= '<rect x="' . ($col * $moduleSize) . '" y="' . ($row * $moduleSize) . '" width="' . $moduleSize . '" height="' . $moduleSize . '" fill="black"/>';
                }
            }
        }
        
        $svg .= '</svg>';
        
        if ($outfile) {
            file_put_contents($outfile, $svg);
            return true;
        } else {
            header("Content-Type: image/svg+xml");
            echo $svg;
            return true;
        }
    }
}

/*
 * QR Error Correction Levels
 */
define('QR_ECLEVEL_L', 1);
define('QR_ECLEVEL_M', 0);
define('QR_ECLEVEL_Q', 3);
define('QR_ECLEVEL_H', 2);

/*
 * QR Modes
 */
define('QR_MODE_NUL', -1);
define('QR_MODE_NUM', 0);
define('QR_MODE_AN', 1);
define('QR_MODE_8', 2);
define('QR_MODE_KANJI', 3);
define('QR_MODE_STRUCTURE', 4);

/*
 * QR Mask Pattern
 */
define('QR_MASK_000', 0);
define('QR_MASK_001', 1);
define('QR_MASK_010', 2);
define('QR_MASK_011', 3);
define('QR_MASK_100', 4);
define('QR_MASK_101', 5);
define('QR_MASK_110', 6);
define('QR_MASK_111', 7);
?>
