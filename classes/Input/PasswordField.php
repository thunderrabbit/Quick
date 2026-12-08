<?php

declare(strict_types=1);

namespace Input;

/**
 * Reads a password a form posted.
 *
 * Quick sits behind DreamHost's ModSecurity (OWASP CRS), which reads every
 * posted field for attack patterns. A generated password holding a dollar
 * sign, some letters and a parenthesis looks to rule 933180 like PHP calling
 * a function through a variable: the request is refused with 418 before PHP
 * runs, and the matched text is written to the error log. So the firewall
 * decides which passwords are allowed, which is not its job.
 *
 * `public/js/send-as-hex.js` therefore sends each password field as the hex
 * of its UTF-8 bytes under `<name>_hex`, and does not send `<name>` at all.
 * Hex is only [0-9a-f], which matches no rule. This reads whichever arrived.
 * A browser without the script posts the plain field as before.
 *
 * Nothing here is secret or cryptographic: hex only changes the shape of the
 * bytes in transit. TLS protects them and the password hash is unchanged.
 *
 * The form says which shape it sent by the field's name, never by a marker
 * inside the value, so no password can be mistaken for an encoded one.
 */
final class PasswordField
{
    public const string HEX_SUFFIX = '_hex';

    /**
     * The password posted as `$name`, or '' when none was.
     *
     * When `<name>_hex` is present it is the only one read: a hex field that
     * is not valid hex gives '', never the plain field, so a request cannot
     * choose between two passwords.
     */
    public static function read(#[\SensitiveParameter] mixed $from, string $name): string
    {
        if (!is_array($from)) {
            return '';
        }

        if (!array_key_exists($name . self::HEX_SUFFIX, $from)) {
            $plain = $from[$name] ?? '';
            return is_string($plain) ? $plain : '';
        }

        $hex = $from[$name . self::HEX_SUFFIX];
        if (!is_string($hex) || $hex === '' || strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
            return '';
        }

        return (string) hex2bin($hex);
    }
}
