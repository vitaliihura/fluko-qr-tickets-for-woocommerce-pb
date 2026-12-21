<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery;

use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Frontend\TemplateLoader;
use Fluko\Tickets\Infrastructure\Qr\PngQr;
use Fluko\Tickets\Kernel\PluginInfo;
use Fluko\Tickets\Vendor\Dompdf\Dompdf;
use Fluko\Tickets\Vendor\Dompdf\Options;

defined('ABSPATH') || exit;

/**
 * Tickets as a PDF, one page each, built in memory for every request and
 * never stored. dompdf only ever sees markup from the plugin's own template
 * and images as data URIs: remote loading, PHP and JavaScript in documents
 * are off, files are read only inside the plugin folder.
 */
final class TicketPdf
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly QrEncoder $qr,
        private readonly TemplateLoader $templates,
    ) {}

    /**
     * dompdf parses HTML with DOM and measures text with mbstring.
     */
    public static function available(): bool
    {
        return extension_loaded('dom') && extension_loaded('mbstring') && function_exists('imagepng');
    }

    /**
     * @param list<TicketView> $views
     */
    public function render(array $views): string
    {
        if (! self::available()) {
            throw new \RuntimeException('PDF tickets need the PHP dom and mbstring extensions.');
        }

        $pages = [];

        foreach ($views as $view) {
            $pages[] = [
                'view' => $view,
                'qr' => 'data:image/png;base64,' . base64_encode(PngQr::render($this->qr->encode($view->url))),
            ];
        }

        $html = $this->templates->renderOwn('ticket-pdf', [
            'pages' => $pages,
            'shop' => get_bloginfo('name'),
            'brand' => Brand::pdf(),
        ]);

        $pdf = new Dompdf($this->options());
        $pdf->loadHtml($html, 'UTF-8');
        $css = (string) file_get_contents($this->info->dir() . 'templates/ticket-pdf.css');
        $pdf->getCss()->load_css($css);
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    private function options(): Options
    {
        $dir = rtrim($this->info->dir(), '/');
        $fonts = $dir . '/fonts';

        $options = new Options();
        $options->setRootDir($dir . '/vendor-prefixed/dompdf/dompdf');
        $options->setChroot([$dir]);
        $options->setFontDir($fonts);
        $options->setFontCache($fonts);
        $options->setTempDir(get_temp_dir());
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols(['data://' => ['rules' => []]]);
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultMediaType('print');
        $options->setDpi(96);

        return $options;
    }
}
