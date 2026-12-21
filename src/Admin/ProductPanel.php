<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Product\TicketSettings;
use Fluko\Tickets\Infrastructure\Product\ProductTickets;
use Fluko\Tickets\Infrastructure\Product\VariationChoice;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The QR ticket flag next to Virtual and Downloadable, the Ticket tab of the
 * product data box and the ticket choice of each variation. Built with the
 * WooCommerce field helpers, so it looks like the rest of the product screen.
 */
final class ProductPanel implements Module
{
    public const TAB = 'fluko_tickets';
    public const PANEL = 'fluko_tickets_product_data';
    public const FIELDS = 'fluko_tickets';
    public const VARIATION_FIELDS = 'fluko_tickets_variation';
    public const VARIATION_CHOICE = 'fluko_tickets_variation_choice';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly ProductTickets $tickets,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('product_type_options', [$this, 'addTypeOption']);
        $this->hooks->filter('woocommerce_product_data_tabs', [$this, 'addTab']);
        $this->hooks->action('woocommerce_product_data_panels', [$this, 'renderPanel'], 10, 0);
        $this->hooks->action('woocommerce_admin_process_product_object', [$this, 'saveProduct']);
        $this->hooks->action('woocommerce_product_after_variable_attributes', [$this, 'renderVariation'], 10, 3);
        $this->hooks->action('woocommerce_admin_process_variation_object', [$this, 'saveVariation'], 10, 2);
        $this->hooks->action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(string $hook): void
    {
        $screen = get_current_screen();

        if ($screen !== null && $screen->post_type === 'product' && in_array($hook, ['post.php', 'post-new.php', 'edit.php'], true)) {
            ProductAssets::enqueue($this->info);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $options
     *
     * @return array<string, array<string, mixed>>
     */
    public function addTypeOption(array $options): array
    {
        // WooCommerce reads the box state from the meta named "_" plus this key.
        $options[ltrim(ProductTickets::ENABLED, '_')] = [
            'id' => ProductTickets::ENABLED,
            'wrapper_class' => 'show_if_simple show_if_variable',
            'label' => __('QR ticket', 'fluko-qr-tickets-for-woocommerce'),
            'description' => __('Every unit bought gets its own ticket with a QR code, checked at the entrance.', 'fluko-qr-tickets-for-woocommerce'),
            'default' => 'no',
        ];

        return $options;
    }

    /**
     * @param array<string, array<string, mixed>> $tabs
     *
     * @return array<string, array<string, mixed>>
     */
    public function addTab(array $tabs): array
    {
        $product = $this->current();
        $classes = ['show_if_simple', 'show_if_variable', 'fluko-tickets-tab'];

        if ($product !== null && $this->tickets->isEnabled($product) && $this->issues($product) !== []) {
            $classes[] = 'fluko-tickets-tab--issues';
        }

        $tabs[self::TAB] = [
            'label' => __('Ticket', 'fluko-qr-tickets-for-woocommerce'),
            'target' => self::PANEL,
            'class' => $classes,
            'priority' => 15,
        ];

        return $tabs;
    }

    public function renderPanel(): void
    {
        $product = $this->current();
        $settings = $product !== null ? $this->tickets->own($product) : new TicketSettings();
        $issues = $product !== null ? $this->issues($product) : [];
        $id = static fn(string $key): string => 'fluko_tickets_' . $key;
        $name = static fn(string $key): string => self::FIELDS . '[' . $key . ']';
        ?>
        <div id="<?php echo esc_attr(self::PANEL); ?>" class="panel woocommerce_options_panel hidden" data-fluko-tickets-settings>
            <?php if ($issues !== []) : ?>
                <div class="fluko-tickets-issues" role="status">
                    <p><strong><?php esc_html_e('Check the ticket settings', 'fluko-qr-tickets-for-woocommerce'); ?></strong></p>
                    <ul>
                        <?php foreach ($issues as $line) : ?>
                            <li><?php echo esc_html($line); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php $this->renderFields($settings, $id, $name, false); ?>
        </div>
        <?php
    }

    /**
     * @param int|string $loop
     * @param array<string, mixed> $data
     */
    public function renderVariation($loop, array $data, \WP_Post $post): void
    {
        $variation = wc_get_product($post->ID);

        if (! $variation instanceof \WC_Product_Variation) {
            return;
        }

        $loop = (int) $loop;
        $choice = $this->tickets->choice($variation);
        $settings = $this->tickets->own($variation);
        $id = static fn(string $key): string => 'fluko_tickets_' . $key . '_' . $loop;
        $name = static fn(string $key): string => self::VARIATION_FIELDS . '[' . $loop . '][' . $key . ']';
        ?>
        <div class="fluko-tickets-variation" data-fluko-tickets-variation>
            <?php
            woocommerce_wp_select([
                'id' => 'fluko_tickets_choice_' . $loop,
                'name' => self::VARIATION_CHOICE . '[' . $loop . ']',
                'label' => __('QR ticket', 'fluko-qr-tickets-for-woocommerce'),
                'options' => Labels::variationChoices(),
                'value' => $choice->value,
                'wrapper_class' => 'form-row form-row-full',
                'custom_attributes' => ['data-fluko-tickets-choice' => ''],
            ]);

        $issues = $choice === VariationChoice::Own ? $this->lines($settings) : [];
        ?>
            <?php if ($issues !== []) : ?>
                <div class="fluko-tickets-issues form-row form-row-full" role="status">
                    <ul>
                        <?php foreach ($issues as $line) : ?>
                            <li><?php echo esc_html($line); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <div class="fluko-tickets-variation__own" data-fluko-tickets-settings data-fluko-tickets-own>
                <?php $this->renderFields($settings, $id, $name, true); ?>
            </div>
        </div>
        <?php
    }

    public function saveProduct(\WC_Product $product): void
    {
        // WooCommerce checked the nonce and the capability before this hook.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if (! isset($_POST[self::FIELDS]) || ! is_array($_POST[self::FIELDS])) {
            return;
        }

        $enabled = isset($_POST[ProductTickets::ENABLED]);
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field in read().
        $submitted = wp_unslash($_POST[self::FIELDS]);
        // phpcs:enable

        $this->tickets->save($product, $enabled, TicketSettings::fromArray(self::read($submitted)));
    }

    public function saveVariation(\WC_Product_Variation $variation, int|string $loop): void
    {
        // WooCommerce checked the save-variations nonce before this hook.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $loop = (int) $loop;
        $choice = isset($_POST[self::VARIATION_CHOICE][$loop]) ? sanitize_key(wp_unslash($_POST[self::VARIATION_CHOICE][$loop])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field in read().
        $submitted = isset($_POST[self::VARIATION_FIELDS][$loop]) && is_array($_POST[self::VARIATION_FIELDS][$loop]) ? wp_unslash($_POST[self::VARIATION_FIELDS][$loop]) : null;
        // phpcs:enable

        if ($choice === '') {
            return;
        }

        $this->tickets->saveVariation(
            $variation,
            VariationChoice::tryFrom($choice) ?? VariationChoice::Inherit,
            is_array($submitted) ? TicketSettings::fromArray(self::read($submitted)) : null,
        );
    }

    /**
     * @param \Closure(string): string $id
     * @param \Closure(string): string $name
     */
    private function renderFields(TicketSettings $settings, \Closure $id, \Closure $name, bool $variation): void
    {
        // Limits on the number fields only help typing: a field hidden for
        // another ticket type must never stop the form from saving, so each
        // limit accepts every value the settings can hold.
        $values = $settings->toArray();
        $row = static fn(string $side): string => $variation ? 'form-row form-row-' . $side : '';
        $field = static function (string $key, string $label, array $args) use ($id, $name, $values, $row): array {
            $side = $args['side'] ?? 'full';
            unset($args['side']);

            // Values given in $args, such as an empty value, win.
            return $args + [
                'id' => $id($key),
                'name' => $name($key),
                'label' => $label,
                'value' => (string) ($values[$key] ?? ''),
                'wrapper_class' => $row($side),
            ];
        };
        $tip = ! $variation;

        echo '<div class="options_group">';
        woocommerce_wp_select($field('mode', __('Ticket type', 'fluko-qr-tickets-for-woocommerce'), [
            'options' => Labels::modes(),
            'desc_tip' => $tip,
            'description' => __('An event has a date. A single visit and a pass can be used on any day while they are valid.', 'fluko-qr-tickets-for-woocommerce'),
            'custom_attributes' => ['data-fluko-tickets-mode' => ''],
        ]));
        echo '</div>';

        echo '<div class="options_group" data-fluko-tickets-show="event">';
        woocommerce_wp_text_input($field('event_start', __('Starts', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'datetime-local',
            'side' => 'first',
            'desc_tip' => $tip,
            'description' => __('Store time. Without an end, entry is open until the end of this day.', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        woocommerce_wp_text_input($field('event_end', __('Ends', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'datetime-local',
            'side' => 'last',
            'desc_tip' => $tip,
            'description' => __('Optional. Entry is open until this time.', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        woocommerce_wp_text_input($field('entry_opens', __('Entry opens', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'number',
            'side' => 'first',
            'desc_tip' => $tip,
            'description' => __('Minutes before the start. 0 opens entry at the start.', 'fluko-qr-tickets-for-woocommerce'),
            'custom_attributes' => ['min' => '0', 'max' => (string) TicketSettings::MAX_ENTRY_OPENS, 'step' => '1'],
        ]));
        woocommerce_wp_text_input($field('venue', __('Venue', 'fluko-qr-tickets-for-woocommerce'), [
            'side' => 'last',
            'placeholder' => __('Hall, address or online', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        echo '</div>';

        echo '<div class="options_group" data-fluko-tickets-show="window passes">';
        woocommerce_wp_text_input($field('entries', __('Entries', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'number',
            'side' => 'first',
            'custom_attributes' => ['min' => '1', 'max' => (string) TicketSettings::MAX_ENTRIES, 'step' => '1', 'data-fluko-tickets-show' => 'passes'],
            'desc_tip' => $tip,
            'description' => __('How many times one ticket lets its holder in.', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        woocommerce_wp_select($field('validity', __('Valid', 'fluko-qr-tickets-for-woocommerce'), [
            'options' => Labels::validities(),
            'side' => 'last',
            'custom_attributes' => ['data-fluko-tickets-validity' => ''],
        ]));
        woocommerce_wp_text_input($field('valid_from', __('First day', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'date',
            'side' => 'first',
            'custom_attributes' => ['data-fluko-tickets-validity-show' => 'dates'],
        ]));
        woocommerce_wp_text_input($field('valid_to', __('Last day', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'date',
            'side' => 'last',
            'custom_attributes' => ['data-fluko-tickets-validity-show' => 'dates'],
            'desc_tip' => $tip,
            'description' => __('Both days are included. Leave one empty for no limit on that side.', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        woocommerce_wp_text_input($field('valid_days', __('Days', 'fluko-qr-tickets-for-woocommerce'), [
            'type' => 'number',
            // Zero means not set; shown empty so the hidden field never blocks
            // the browser check of the form.
            'value' => $settings->validDays > 0 ? (string) $settings->validDays : '',
            'side' => 'first',
            'custom_attributes' => ['min' => '1', 'max' => (string) TicketSettings::MAX_DAYS, 'step' => '1', 'data-fluko-tickets-validity-show' => 'days'],
            'desc_tip' => $tip,
            'description' => __('The day of purchase counts as the first day.', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        echo '</div>';

        echo '<div class="options_group">';
        woocommerce_wp_textarea_input($field('terms', __('Terms on the ticket', 'fluko-qr-tickets-for-woocommerce'), [
            'rows' => 3,
            'style' => $variation ? '' : 'height: auto;',
            'placeholder' => __('For example, refund and exchange conditions', 'fluko-qr-tickets-for-woocommerce'),
            'desc_tip' => $tip,
            'description' => __('Shown in the ticket email and on the ticket page.', 'fluko-qr-tickets-for-woocommerce'),
        ]));
        echo '</div>';
    }

    /**
     * Problems of the product and of its variations with own settings, as
     * lines for the tab.
     *
     * @return list<string>
     */
    private function issues(\WC_Product $product): array
    {
        $lines = $this->lines($this->tickets->own($product));

        if (! $product instanceof \WC_Product_Variable) {
            return $lines;
        }

        foreach ($product->get_children() as $childId) {
            $variation = wc_get_product($childId);

            if (! $variation instanceof \WC_Product_Variation || $this->tickets->choice($variation) !== VariationChoice::Own) {
                continue;
            }

            foreach ($this->lines($this->tickets->own($variation)) as $line) {
                /* translators: 1: variation name, 2: description of a problem. */
                $lines[] = sprintf(__('%1$s: %2$s', 'fluko-qr-tickets-for-woocommerce'), wp_strip_all_tags($variation->get_formatted_name()), $line);
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function lines(TicketSettings $settings): array
    {
        $issues = $settings->issues(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), wp_timezone());

        return array_map([Labels::class, 'issue'], $issues);
    }

    private function current(): ?\WC_Product
    {
        global $post;

        $product = $post instanceof \WP_Post ? wc_get_product($post->ID) : null;

        return $product instanceof \WC_Product ? $product : null;
    }

    /**
     * Submitted values cleaned per field. The domain then checks formats and
     * ranges.
     *
     * @param array<array-key, mixed> $submitted
     *
     * @return array<string, string>
     */
    private static function read(array $submitted): array
    {
        $out = [];

        foreach ((new TicketSettings())->toArray() as $key => $default) {
            $value = $submitted[$key] ?? '';
            $value = is_scalar($value) ? (string) $value : '';
            $out[$key] = $key === 'terms' ? sanitize_textarea_field($value) : sanitize_text_field($value);
        }

        return $out;
    }
}
