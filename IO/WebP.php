<?php

/*
  IO_WebP class - 2.1.0
  (c) 2019/08/22 yoya@awm.jp
  ref) http://pwiki.awm.jp/~yoya/?WebP
  https://developers.google.com/speed/webp/docs/riff_container
  https://tools.ietf.org/html/rfc6386#page-121
 */

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Bit.php';
}

class IO_WebP {
    var $_webpdata = null;
    var $FileHeader = null;
    var $ChunkList = null;
    function parse($webpdata) {
        $this->_webpdata = $webpdata;
        $bit = new IO_Bit();
        $bit->input($webpdata);
        // FileHader
        $this->FileHeader = [
            "FourCC" => $bit->getData(4),
            "Size" => $bit->getUI32LE(),
            "Signature"  => $bit->getData(4),
        ];
        $this->ChunkList = [];
        while ($bit->hasNextData(4)) {
            $this->ChunkList []= $this->parseChunk($bit);
        }
    }
    function parseChunk($bit) {
        list($base_offset, $dummy) = $bit->getOffset();
        $ChunkHeader = $bit->getData(4);
        $tagSize = $bit->getUI32LE();
        $chunk = [ "Header" => $ChunkHeader,
                   "TagSize" => $tagSize ];
        switch ($ChunkHeader) {
        case "VP8 ":
            $tmp = $bit->getUI8() | ($bit->getUI8() << 8) | ($bit->getUI8() << 16);
            $chunk["key_frame"] = $tmp & 0x1;
            $chunk["version"] = ($tmp >> 1) & 0x7;
            $chunk["show_frame"] = ($tmp >> 4) & 0x1;
            $chunk["first_part_size"] = ($tmp >> 5) & 0x7FFFF;
            $start_code = $bit->getData(3);
            $tmp = $bit->getUI16LE();
            $chunk["width"] = $tmp & 0x3FFF;
            $chunk["horizontal_scale"] = $tmp >> 14;
            $tmp = $bit->getUI16LE();
            $chunk["height"] = $tmp & 0x3FFF;
            $chunk["vertical_scale"] = $tmp >> 14;
            break;
        case "VP8L": // Lossless
            $sig = $bit->getUI8();
            if ($sig != 0x2f) {
                fprintf(STDERR, "warning: VP8L invalid signature:".$sig.PHP_EOL);
            }
            $chunk["signature"] = $sig;
            $chunk["image_width"] = $bit->getUIBitsLSB(14) + 1;
            $chunk["image_height"] = $bit->getUIBitsLSB(14) + 1;
            $chunk["alpha_is_used"] = $bit->getUIBitsLSB(1);
            $chunk["version_number"] = $bit->getUIBitsLSB(3);
            break;
        case "VP8X": // Extended
            $chunk["Rsv"] = $bit->getUIBits(2);  // reserved
            $chunk["I"] = $bit->getUIBits(1);  // ICC Profild
            $chunk["L"] = $bit->getUIBits(1);  // Alpha plane
            $chunk["E"] = $bit->getUIBits(1);  // Exif
            $chunk["X"] = $bit->getUIBits(1);  // XMP
            $chunk["A"] = $bit->getUIBits(1);  // Animation
            $chunk["R"] = $bit->getUIBits(1);  // reserved
            $chunk["Reserved"] = $bit->getUIBits(24);
            $chunk["image_width"] = $bit->getUI24LE() + 1;
            $chunk["image_height"] = $bit->getUI24LE() + 1;
            break;
        case "ALPH":
            $chunk["Rsv"] = $bit->getUIBits(2);  // Reserved
            $chunk["P"] = $bit->getUIBits(2);  // Processing
            $chunk["F"] = $bit->getUIBits(2);  // Filtering method
            $chunk["C"] = $bit->getUIBits(2);  // Compression
        default:
            break;
        }
        $chunk["_offset"] = $base_offset; // in the input, for -h and build
        $bit->setOffset($base_offset + 8 + $tagSize + ($tagSize & 1), 0);
        return $chunk;
    }
    
     function dump($opts) {
         $hexdump = ! empty($opts['hexdump']);
         if ($hexdump) {
             $bit = new IO_Bit();
             $bit->input($this->_webpdata);
         }
         echo "FourCC:".$this->FileHeader["FourCC"];
         echo " Size:".$this->FileHeader["Size"];
         echo " Signature:".$this->FileHeader["Signature"];
         echo PHP_EOL;
         if ($hexdump) {
             $bit->hexdump(0, 12);
         }
         foreach ($this->ChunkList as $chunk) {
             $Header = $chunk["Header"];
             echo "Header:".$Header." TagSize:".$chunk["TagSize"];
             echo PHP_EOL;
             switch ($Header) {
             case "VP8 ":
                 echo "    key_frame:".$chunk["key_frame"];
                 echo " version:".$chunk["version"] ;
                 echo " show_frame:".$chunk["show_frame"];
                 echo " first_part_size:".$chunk["first_part_size"];
                 echo PHP_EOL;
                 echo "    width:".$chunk["width"];
                 echo " horizontal_scale:".$chunk["horizontal_scale"];
                 echo " height:".$chunk["height"];
                 echo " vertical_scale:".$chunk["vertical_scale"];
                 break;
             case "VP8L":
                 echo " signature:0x".dechex($chunk["signature"]);
                 echo " image_width:".$chunk["image_width"];
                 echo " image_height:".$chunk["image_height"];
                 break;
             case "VP8X":
                 echo "    I(icc):".$chunk["I"];
                 echo " L(alpha):".$chunk["L"];
                 echo " E(exif):".$chunk["E"];
                 echo " X(xmp):".$chunk["X"];
                 echo " A(anim):".$chunk["A"];
                 echo PHP_EOL;
                 echo "    image_width:".$chunk["image_width"];
                 echo " image_height:".$chunk["image_height"];
                 break;
             case "ALPH":
                 echo "    P(process):".$chunk["P"];
                 echo " F(filter):".$chunk["F"];
                 echo " C(compress):".$chunk["C"];
                 echo PHP_EOL;
                 echo "    (alpha bitstream)";
                 break;
             }
             echo PHP_EOL;
             if ($hexdump && isset($chunk["_offset"])) {
                 // chunk header, payload and pad byte in the input
                 $offset = $chunk["_offset"];
                 $size = $this->getInputUI32LE($offset + 4);
                 $length = min(8 + $size + ($size & 1), strlen($this->_webpdata) - $offset);
                 $bit->hexdump($offset, $length);
             }
         }
     }
    function getInputUI32LE($offset) {
        $bit = new IO_Bit();
        $bit->input($this->_webpdata);
        $bit->setOffset($offset, 0);
        return $bit->getUI32LE();
    }
    /*
     * build: RIFF header and chunks. The parsed header fields of VP8, VP8L,
     * VP8X and ALPH are written from the chunk; the rest of the payload,
     * other chunks (ICCP, ANIM, ANMF, EXIF, XMP, ...), the VP8 start code
     * and the pad byte are copied from the input. RIFF Size and TagSize
     * are recomputed.
     */
    function build($opts = []) {
        $body = "";
        foreach ($this->ChunkList as $idx => $chunk) {
            $body .= $this->buildChunk($idx, $chunk);
        }
        $bit = new IO_Bit();
        $bit->putData($this->FileHeader["FourCC"], 4);
        $bit->putUI32LE(4 + strlen($body));
        $bit->putData($this->FileHeader["Signature"], 4);
        return $bit->output().$body;
    }
    function buildChunk($idx, $chunk) {
        $Header = $chunk["Header"];
        if (strlen($Header) !== 4) {
            throw new Exception("build: chunk[$idx] Header must be 4 bytes");
        }
        // length of the fields parse reads
        $fieldsLength = array("VP8 " => 10, "VP8L" => 5, "VP8X" => 10, "ALPH" => 1);
        $hlen = isset($fieldsLength[$Header]) ? $fieldsLength[$Header] : 0;
        $origSize = null;
        if (isset($chunk["_offset"])) {
            $offset = $chunk["_offset"];
            $origSize = $this->getInputUI32LE($offset + 4);
            if (strlen($this->_webpdata) < $offset + 8 + $origSize) {
                throw new Exception("build: chunk[$idx]($Header) is cut off in the input");
            }
            $payload = substr($this->_webpdata, $offset + 8, $origSize);
            if ($origSize < $hlen) {
                throw new Exception("build: chunk[$idx]($Header) is shorter($origSize) than its header fields($hlen)");
            }
        } else if ($Header === "VP8X") {
            $payload = ""; // all of it is in the fields
        } else {
            throw new Exception("build: chunk[$idx]($Header) has no payload (no _offset)");
        }
        $bit = new IO_Bit();
        switch ($Header) {
        case "VP8 ":
            $tmp = $chunk["key_frame"] | ($chunk["version"] << 1) |
                 ($chunk["show_frame"] << 4) | ($chunk["first_part_size"] << 5);
            $bit->putUI16LE($tmp & 0xFFFF);
            $bit->putUI8($tmp >> 16);
            $bit->putData(substr($payload, 3, 3)); // start code
            $bit->putUI16LE($chunk["width"] | ($chunk["horizontal_scale"] << 14));
            $bit->putUI16LE($chunk["height"] | ($chunk["vertical_scale"] << 14));
            break;
        case "VP8L":
            $bit->putUI8($chunk["signature"]);
            $bit->putUIBitsLSB($chunk["image_width"] - 1, 14);
            $bit->putUIBitsLSB($chunk["image_height"] - 1, 14);
            $bit->putUIBitsLSB($chunk["alpha_is_used"], 1);
            $bit->putUIBitsLSB($chunk["version_number"], 3);
            break;
        case "VP8X":
            $bit->putUIBits($chunk["Rsv"], 2);
            $bit->putUIBits($chunk["I"], 1);
            $bit->putUIBits($chunk["L"], 1);
            $bit->putUIBits($chunk["E"], 1);
            $bit->putUIBits($chunk["X"], 1);
            $bit->putUIBits($chunk["A"], 1);
            $bit->putUIBits($chunk["R"], 1);
            $bit->putUIBits($chunk["Reserved"], 24);
            foreach (array($chunk["image_width"] - 1, $chunk["image_height"] - 1) as $v) {
                $bit->putUI16LE($v & 0xFFFF);
                $bit->putUI8($v >> 16);
            }
            break;
        case "ALPH":
            $bit->putUIBits($chunk["Rsv"], 2);
            $bit->putUIBits($chunk["P"], 2);
            $bit->putUIBits($chunk["F"], 2);
            $bit->putUIBits($chunk["C"], 2);
            break;
        }
        $data = $bit->output().substr($payload, $hlen);
        $size = strlen($data);
        $out = new IO_Bit();
        $out->putData($Header);
        $out->putUI32LE($size);
        $out->putData($data);
        if ($size & 1) {
            // pad byte: as in the input, or 0
            $pad = "\0";
            if (! is_null($origSize) && ($origSize & 1) &&
                ($chunk["_offset"] + 8 + $origSize < strlen($this->_webpdata))) {
                $pad = $this->_webpdata[$chunk["_offset"] + 8 + $origSize];
            }
            $out->putData($pad);
        }
        return $out->output();
    }
}
