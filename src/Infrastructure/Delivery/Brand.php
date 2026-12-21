<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery;

use Fluko\Tickets\Admin\Settings;

defined('ABSPATH') || exit;

/**
 * The shop logo and colour on the ticket page and in the PDF, from the
 * plugin settings.
 */
final class Brand
{
    /** A larger logo is left out of the PDF instead of making it heavy. */
    private const PDF_MAX_BYTES = 1048576;

    /**
     * @return array{logo: string, color: string}
     */
    public static function page(): array
    {
        $settings = Settings::all();
        $logo = $settings['logo'] > 0 ? wp_get_attachment_image_url($settings['logo'], 'medium') : false;

        return ['logo' => is_string($logo) ? $logo : '', 'color' => $settings['color']];
    }

    /**
     * The logo as a data address: dompdf runs with remote files off and
     * reads nothing outside the plugin folder.
     *
     * @return array{logo: string, color: string}
     */
    public static function pdf(): array
    {
        $settings = Settings::all();

        return ['logo' => $settings['logo'] > 0 ? self::data($settings['logo']) : '', 'color' => $settings['color']];
    }

    private static function data(int $id): string
    {
        $file = get_attached_file($id);
        $medium = image_get_intermediate_size($id, 'medium');

        if (is_array($medium) && isset($medium['path']) && is_string($file)) {
            $uploads = wp_get_upload_dir();
            $candidate = trailingslashit($uploads['basedir']) . $medium['path'];
            $file = is_readable($candidate) ? $candidate : $file;
        }

        if (! is_string($file) || ! is_readable($file) || filesize($file) > self::PDF_MAX_BYTES) {
            return '';
        }

        $type = wp_check_filetype($file)['type'];

        if (! in_array($type, ['image/png', 'image/jpeg'], true)) {
            return '';
        }

        $bytes = file_get_contents($file);

        if (! is_string($bytes) || $bytes === '') {
            return '';
        }

        if ($type === 'image/png') {
            $bytes = self::opaque($bytes);
        }

        return $bytes !== '' ? 'data:' . $type . ';base64,' . base64_encode($bytes) : '';
    }

    /**
     * The PNG laid on white, the colour of the PDF page. dompdf splits the
     * alpha channel of a transparent PNG with Imagick when the extension is
     * loaded, and an Imagick built without PNG support, common in CLI and
     * cron, throws there and leaves the email without its PDF. An opaque PNG
     * takes the plain path.
     */
    private static function opaque(string $bytes): string
    {
        $image = @imagecreatefromstring($bytes); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file only drops the logo.

        if ($image === false) {
            return '';
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);

        if ($canvas === false) {
            return '';
        }

        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
