<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Product;

use Fluko\Tickets\Domain\Product\TicketSettings;

defined('ABSPATH') || exit;

/**
 * Ticket settings in product meta. A simple or variable product turns
 * tickets on with one flag; each variation of a ticket product either
 * follows the product, has settings of its own or sells without a ticket.
 * Other product types never issue tickets.
 */
final class ProductTickets
{
    public const ENABLED = '_fluko_tickets_enabled';
    public const SETTINGS = '_fluko_tickets';
    public const VARIATION = '_fluko_tickets_variation';

    private const TYPES = ['simple', 'variable'];

    public static function supports(\WC_Product $product): bool
    {
        return in_array($product->get_type(), self::TYPES, true);
    }

    public function isEnabled(\WC_Product $product): bool
    {
        return self::supports($product) && $product->get_meta(self::ENABLED) === 'yes';
    }

    /**
     * The settings stored on the product or variation itself, whether or
     * not tickets are on.
     */
    public function own(\WC_Product $product): TicketSettings
    {
        $stored = $product->get_meta(self::SETTINGS);

        return TicketSettings::fromArray(is_array($stored) ? $stored : []);
    }

    public function choice(\WC_Product $variation): VariationChoice
    {
        return VariationChoice::tryFrom((string) $variation->get_meta(self::VARIATION)) ?? VariationChoice::Inherit;
    }

    /**
     * The settings tickets of this product or variation are issued with, or
     * null when it sells without tickets.
     */
    public function resolve(\WC_Product $product): ?TicketSettings
    {
        if (! $product instanceof \WC_Product_Variation) {
            return $this->isEnabled($product) ? $this->own($product) : null;
        }

        $parent = wc_get_product($product->get_parent_id());

        if (! $parent instanceof \WC_Product || ! $this->isEnabled($parent)) {
            return null;
        }

        return match ($this->choice($product)) {
            VariationChoice::Inherit => $this->own($parent),
            VariationChoice::Own => $this->own($product),
            VariationChoice::None => null,
        };
    }

    public function save(\WC_Product $product, bool $enabled, TicketSettings $settings): void
    {
        $product->update_meta_data(self::ENABLED, $enabled ? 'yes' : 'no');
        $product->update_meta_data(self::SETTINGS, $settings->toArray());
    }

    public function saveVariation(\WC_Product $variation, VariationChoice $choice, ?TicketSettings $settings): void
    {
        $variation->update_meta_data(self::VARIATION, $choice->value);

        if ($settings !== null) {
            $variation->update_meta_data(self::SETTINGS, $settings->toArray());
        }
    }
}
