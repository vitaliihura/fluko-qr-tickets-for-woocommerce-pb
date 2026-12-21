<?php

namespace Fluko\Tickets\Vendor\Masterminds\HTML5\Parser;

use Fluko\Tickets\Vendor\Masterminds\HTML5\Entities;
/**
 * Manage entity references.
 *
 * This is a simple resolver for HTML5 character reference entitites. See Entities for the list of supported entities.
 */
class CharacterReference
{
    protected static $numeric_mask = array(0x0, 0x10ffff, 0, 0x1fffff);
    /**
     * Replacements for C1 control code points, from the numeric character reference end state.
     *
     * @see https://html.spec.whatwg.org/multipage/parsing.html#numeric-character-reference-end-state
     */
    protected static $c1_replacements = array(0x80 => 0x20ac, 0x82 => 0x201a, 0x83 => 0x192, 0x84 => 0x201e, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021, 0x88 => 0x2c6, 0x89 => 0x2030, 0x8a => 0x160, 0x8b => 0x2039, 0x8c => 0x152, 0x8e => 0x17d, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201c, 0x94 => 0x201d, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x2dc, 0x99 => 0x2122, 0x9a => 0x161, 0x9b => 0x203a, 0x9c => 0x153, 0x9e => 0x17e, 0x9f => 0x178);
    /**
     * Given a name (e.g. 'amp'), lookup the UTF-8 character ('&').
     *
     * @param string $name The name to look up.
     *
     * @return string The character sequence. In UTF-8 this may be more than one byte.
     */
    public static function lookupName($name)
    {
        // Do we really want to return NULL here? or FFFD
        return isset(Entities::$byName[$name]) ? Entities::$byName[$name] : null;
    }
    /**
     * Given a decimal number, return the UTF-8 character.
     *
     * @param $int
     *
     * @return false|string|string[]|null
     */
    public static function lookupDecimal($int)
    {
        $code = is_float($int) ? 0x110000 : (int) $int;
        if (0 === $code || $code > 0x10ffff || $code >= 0xd800 && $code <= 0xdfff) {
            $code = 0xfffd;
        } elseif (isset(static::$c1_replacements[$code])) {
            $code = static::$c1_replacements[$code];
        }
        return mb_decode_numericentity('&#' . $code . ';', static::$numeric_mask, 'utf-8');
    }
    /**
     * Given a hexadecimal number, return the UTF-8 character.
     *
     * @param $hexdec
     *
     * @return false|string|string[]|null
     */
    public static function lookupHex($hexdec)
    {
        return static::lookupDecimal(hexdec($hexdec));
    }
}
