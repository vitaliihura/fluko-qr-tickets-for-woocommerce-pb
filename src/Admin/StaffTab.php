<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Domain\Qr\SvgQr;
use Fluko\Tickets\Domain\Staff\StaffKey;
use Fluko\Tickets\Frontend\ScannerPage;
use Fluko\Tickets\Infrastructure\Storage\StaffKeyRepository;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Staff links tab: personal links that let a person without a WordPress
 * account check tickets, with an end date, products and a revoke button.
 * The key is shown once, right after it is made; the database keeps only
 * its hash.
 */
final class StaffTab implements Module
{
    public const ACTION = 'fluko_tickets_staff_key';
    private const FRESH = 'fluko_tickets_fresh_key_';
    private const LABEL_MAX = 100;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly StaffKeyRepository $keys,
        private readonly QrEncoder $qr,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'handle'], 10, 0);
    }

    public function handle(): void
    {
        check_admin_referer(self::ACTION);

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to change staff links.', 'fluko-qr-tickets-for-woocommerce'), '', ['response' => 403]);
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
        $do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';

        if ($do === 'revoke') {
            $id = isset($_POST['key']) ? absint(wp_unslash($_POST['key'])) : 0;
            $key = $this->keys->find($id);

            if ($key !== null && $this->keys->revoke($id, new \DateTimeImmutable('now', new \DateTimeZone('UTC')))) {
                /* translators: %s: name of the staff link. */
                Flash::add('success', sprintf(__('The link %s no longer works. Phones that used it are signed out at the next scan.', 'fluko-qr-tickets-for-woocommerce'), $key->label));
            } else {
                Flash::add('error', __('The link could not be turned off. Reload the page and try again.', 'fluko-qr-tickets-for-woocommerce'));
            }
        } elseif ($do === 'create') {
            $label = isset($_POST['label']) ? trim(sanitize_text_field(wp_unslash($_POST['label']))) : '';
            $products = isset($_POST['products']) && is_array($_POST['products']) ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['products']))))) : [];
            $until = isset($_POST['until']) ? sanitize_text_field(wp_unslash($_POST['until'])) : '';
            // phpcs:enable
            $this->create($label, $products, $until);
        }

        wp_safe_redirect($this->info->settingsUrl('staff'));
        exit;
    }

    public function render(): void
    {
        $fresh = $this->takeFresh();
        $keys = $this->keys->all();
        $products = TicketProducts::all();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        ?>
        <div class="fluko-admin__stack">
            <?php if ($fresh !== null) : ?>
                <?php $this->renderFresh($fresh['label'], $fresh['secret']); ?>
            <?php endif; ?>

            <section class="fluko-admin__card">
                <div class="fluko-admin__card-head">
                    <div>
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Staff links', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('A personal link opens the scanner on the phone of a volunteer or temporary staff without a WordPress account. Staff with an account sign in instead: administrators, shop managers and the Ticket checker role can check tickets.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    </div>
                    <button type="button" class="fluko-btn fluko-btn--ink fluko-btn--sm" data-fluko-dialog-open="fluko-tickets-new-key"><?php esc_html_e('New link', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                </div>

                <?php if ($keys === []) : ?>
                    <p class="fluko-admin__empty"><?php esc_html_e('No staff links yet.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                <?php else : ?>
                    <table class="fluko-table fluko-tickets-keys">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Name', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Checks', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Works until', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Last used', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'fluko-qr-tickets-for-woocommerce'); ?></span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($keys as $key) : ?>
                                <tr>
                                    <td data-label="<?php esc_attr_e('Name', 'fluko-qr-tickets-for-woocommerce'); ?>"><strong><?php echo esc_html($key->label); ?></strong></td>
                                    <td data-label="<?php esc_attr_e('Checks', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($this->scope($key)); ?></td>
                                    <td data-label="<?php esc_attr_e('Works until', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($key->expiresAt !== null ? self::when($key->expiresAt) : __('No end date', 'fluko-qr-tickets-for-woocommerce')); ?></td>
                                    <td data-label="<?php esc_attr_e('Last used', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($key->lastUsedAt !== null ? self::when($key->lastUsedAt) : __('Not yet', 'fluko-qr-tickets-for-woocommerce')); ?></td>
                                    <td data-label="<?php esc_attr_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php $this->renderStatus($key, $now); ?></td>
                                    <td data-label="<?php esc_attr_e('Actions', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                        <?php if ($key->isActive($now)) : ?>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                                <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                                                <input type="hidden" name="do" value="revoke">
                                                <input type="hidden" name="key" value="<?php echo esc_attr((string) $key->id); ?>">
                                                <?php wp_nonce_field(self::ACTION); ?>
                                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"
                                                    data-fluko-tickets-confirm="<?php esc_attr_e('Turn this link off? The phones that use it stop checking tickets at once.', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php esc_html_e('Turn off', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        </div>

        <dialog class="fluko-admin fluko-dialog" id="fluko-tickets-new-key" aria-labelledby="fluko-tickets-new-key-title">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <div class="fluko-dialog__head">
                    <h2 class="fluko-dialog__title" id="fluko-tickets-new-key-title"><?php esc_html_e('New staff link', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                    <button type="button" class="fluko-dialog__close" data-fluko-dialog-close aria-label="<?php esc_attr_e('Close', 'fluko-qr-tickets-for-woocommerce'); ?>">
                        <svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 3.5l9 9m0-9l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/></svg>
                    </button>
                </div>
                <div class="fluko-dialog__body">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                    <input type="hidden" name="do" value="create">
                    <?php wp_nonce_field(self::ACTION); ?>
                    <div class="fluko-admin__fields">
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-tickets-key-label"><?php esc_html_e('Name', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                            <input class="fluko-field" id="fluko-tickets-key-label" name="label" required maxlength="<?php echo esc_attr((string) self::LABEL_MAX); ?>"
                                placeholder="<?php esc_attr_e('Main entrance, Olena', 'fluko-qr-tickets-for-woocommerce'); ?>">
                            <p class="fluko-admin__field-hint"><?php esc_html_e('Shown on the scanner and in the check-in log.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                        </div>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-tickets-key-until"><?php esc_html_e('Works until', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                            <input class="fluko-field" type="date" id="fluko-tickets-key-until" name="until" min="<?php echo esc_attr((string) wp_date('Y-m-d')); ?>">
                            <p class="fluko-admin__field-hint"><?php esc_html_e('To the end of that day in the shop time zone. Leave empty to keep the link until you turn it off.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                        </div>
                        <fieldset class="fluko-admin__field">
                            <legend class="fluko-label"><?php esc_html_e('Tickets it checks', 'fluko-qr-tickets-for-woocommerce'); ?></legend>
                            <?php if ($products === []) : ?>
                                <p class="fluko-admin__field-hint"><?php esc_html_e('No ticket products yet: the link will check every ticket.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                            <?php else : ?>
                                <?php foreach ($products as $id => $productName) : ?>
                                    <label class="fluko-check">
                                        <input type="checkbox" class="fluko-check__input" name="products[]" value="<?php echo esc_attr((string) $id); ?>">
                                        <span><?php echo esc_html($productName); ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <p class="fluko-admin__field-hint"><?php esc_html_e('With nothing picked, the link checks every ticket.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                            <?php endif; ?>
                        </fieldset>
                    </div>
                </div>
                <div class="fluko-dialog__foot">
                    <button type="button" class="fluko-btn fluko-btn--line" data-fluko-dialog-close><?php esc_html_e('Cancel', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                    <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Make the link', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                </div>
            </form>
        </dialog>
        <?php
    }

    /**
     * @param list<int> $products
     */
    private function create(string $label, array $products, string $until): void
    {
        if ($label === '') {
            Flash::add('error', __('Give the link a name, such as the entrance or the person.', 'fluko-qr-tickets-for-woocommerce'));

            return;
        }

        $expires = null;

        if ($until !== '') {
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $until, wp_timezone());

            if ($day === false || $day->format('Y-m-d') !== $until) {
                Flash::add('error', __('The end date is not a date. Pick it in the calendar or leave it empty.', 'fluko-qr-tickets-for-woocommerce'));

                return;
            }

            // The last second of the day in the shop time zone.
            $expires = $day->modify('+1 day')->modify('-1 second')->setTimezone(new \DateTimeZone('UTC'));

            if ($expires < new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
                Flash::add('error', __('The end date has passed. Pick today or a later day.', 'fluko-qr-tickets-for-woocommerce'));

                return;
            }
        }

        $created = $this->keys->create(mb_substr($label, 0, self::LABEL_MAX), $products, $expires, get_current_user_id());
        // The key lives here for one page view only and is never shown again.
        set_transient(self::FRESH . get_current_user_id(), ['label' => $created['key']->label, 'secret' => $created['secret']], 2 * MINUTE_IN_SECONDS);
    }

    /**
     * @return array{label: string, secret: string}|null
     */
    private function takeFresh(): ?array
    {
        $fresh = get_transient(self::FRESH . get_current_user_id());
        delete_transient(self::FRESH . get_current_user_id());

        if (! is_array($fresh) || ! is_string($fresh['label'] ?? null) || ! is_string($fresh['secret'] ?? null)) {
            return null;
        }

        return ['label' => $fresh['label'], 'secret' => $fresh['secret']];
    }

    private function renderFresh(string $label, string $secret): void
    {
        $url = ScannerPage::staffUrl($secret);
        /* translators: %s: name of the staff link. */
        $alt = sprintf(__('QR code of the staff link %s', 'fluko-qr-tickets-for-woocommerce'), $label);
        ?>
        <section class="fluko-admin__card fluko-tickets-fresh" aria-labelledby="fluko-tickets-fresh-title">
            <h2 class="fluko-admin__card-title" id="fluko-tickets-fresh-title">
                <?php
                /* translators: %s: name of the staff link. */
                echo esc_html(sprintf(__('Link for %s is ready', 'fluko-qr-tickets-for-woocommerce'), $label));
        ?>
            </h2>
            <div class="fluko-admin__message fluko-admin__message--warning" role="status"><p><?php esc_html_e('This link is shown once. Copy it or scan the QR code with the staff phone now. Anyone with the link can check tickets until you turn it off.', 'fluko-qr-tickets-for-woocommerce'); ?></p></div>
            <div class="fluko-tickets-fresh__body">
                <div class="fluko-tickets-fresh__qr">
                    <?php echo SvgQr::render($this->qr->encode($url), $alt); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by the plugin from the matrix, the label is escaped there.?>
                </div>
                <div class="fluko-tickets-fresh__text">
                    <p><?php esc_html_e('On the staff phone, open the camera and point it at the code, or send the link in a private message. The scanner remembers the link, so the next time it opens from the bookmark or the home screen.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    <div class="fluko-copy">
                        <code><?php echo esc_html($url); ?></code>
                        <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-copy="<?php echo esc_attr($url); ?>"><?php esc_html_e('Copy', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                    </div>
                </div>
            </div>
        </section>
        <?php
    }

    private function renderStatus(StaffKey $key, \DateTimeImmutable $now): void
    {
        [$tone, $text] = match (true) {
            $key->revokedAt !== null => ['error', __('Turned off', 'fluko-qr-tickets-for-woocommerce')],
            ! $key->isActive($now) => ['warning', __('Expired', 'fluko-qr-tickets-for-woocommerce')],
            default => ['ok', __('Works', 'fluko-qr-tickets-for-woocommerce')],
        };
        ?>
        <span class="fluko-badge fluko-badge--<?php echo esc_attr($tone); ?>"><?php echo esc_html($text); ?></span>
        <?php
    }

    private function scope(StaffKey $key): string
    {
        if ($key->products === []) {
            return __('All tickets', 'fluko-qr-tickets-for-woocommerce');
        }

        return implode(', ', array_map(TicketProducts::name(...), $key->products));
    }

    private static function when(\DateTimeImmutable $time): string
    {
        return wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $time->getTimestamp()) ?: '';
    }
}
