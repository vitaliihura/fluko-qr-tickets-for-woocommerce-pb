<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Storage;

defined('ABSPATH') || exit;

/**
 * The three tables of the plugin. Tickets live here and not in order meta:
 * a code lookup at the entrance is one indexed read on any store size, and
 * HPOS and the posts table stay untouched. Times are UTC.
 */
final class Tables
{
    public const TICKETS = 'fluko_tickets';
    public const SCANS = 'fluko_ticket_scans';
    public const KEYS = 'fluko_ticket_keys';

    public static function tickets(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::TICKETS;
    }

    public static function scans(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::SCANS;
    }

    public static function keys(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::KEYS;
    }

    /**
     * Statements for dbDelta, which compares them with the live tables and
     * adds what is missing. Its format is strict: two spaces after PRIMARY
     * KEY, one column or key per line.
     *
     * @return list<string>
     */
    public static function schema(): array
    {
        global $wpdb;

        $collate = $wpdb->get_charset_collate();

        return [
            'CREATE TABLE ' . self::tickets() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token char(26) NOT NULL,
  code char(10) NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  order_item_id bigint(20) unsigned NOT NULL,
  unit smallint(5) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  mode varchar(10) NOT NULL,
  valid_from datetime NULL DEFAULT NULL,
  valid_to datetime NULL DEFAULT NULL,
  uses_total smallint(5) unsigned NOT NULL DEFAULT 1,
  uses_left smallint(5) unsigned NOT NULL DEFAULT 1,
  status varchar(10) NOT NULL DEFAULT 'valid',
  void_reason varchar(20) NOT NULL DEFAULT '',
  holder_name varchar(200) NOT NULL DEFAULT '',
  holder_email varchar(200) NOT NULL DEFAULT '',
  snapshot longtext NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  UNIQUE KEY code (code),
  UNIQUE KEY order_unit (order_item_id,unit),
  KEY order_id (order_id),
  KEY product_status (product_id,status),
  KEY holder_email (holder_email),
  KEY valid_to (valid_to)
) {$collate};",
            'CREATE TABLE ' . self::scans() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ticket_id bigint(20) unsigned NOT NULL DEFAULT 0,
  result varchar(20) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  key_id bigint(20) unsigned NOT NULL DEFAULT 0,
  device varchar(64) NOT NULL DEFAULT '',
  undone_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY ticket_id (ticket_id),
  KEY created_at (created_at)
) {$collate};",
            'CREATE TABLE ' . self::keys() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  key_hash char(64) NOT NULL,
  label varchar(100) NOT NULL DEFAULT '',
  products text NOT NULL,
  expires_at datetime NULL DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  last_used_at datetime NULL DEFAULT NULL,
  revoked_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY key_hash (key_hash)
) {$collate};",
        ];
    }

    public static function utc(?\DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function time(mixed $value): ?\DateTimeImmutable
    {
        if (! is_string($value) || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
