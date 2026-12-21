<?php

declare(strict_types=1);

namespace Fluko\Tickets;

use Fluko\Tickets\Kernel\Admin\AdminUi;
use Fluko\Tickets\Kernel\Admin\Diagnostics;
use Fluko\Tickets\Kernel\Container;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Kernel;
use Fluko\Tickets\Kernel\Log\DebugMode;
use Fluko\Tickets\Kernel\Log\Logger;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;
use Fluko\Tickets\Kernel\Privacy;
use Fluko\Tickets\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Every service of the plugin and the order modules start in. Adding a
 * feature means one factory here and one line in modules().
 */
final class Services
{
    public static function container(string $file): Container
    {
        $info = new PluginInfo(
            file: $file,
            version: VERSION,
            slug: 'fluko-qr-tickets-for-woocommerce',
            name: 'Fluko QR Tickets for WooCommerce',
            capability: 'manage_woocommerce',
            woo: true,
            settingsPage: Admin\SettingsPage::SLUG,
        );

        $c = new Container();

        Kernel::register($c, $info, logKeys: []);

        // The kernel text about the log, followed by what tickets keep.
        $c->set(Privacy::class, static fn() => new Privacy(
            $info,
            static fn(): array => Infrastructure\Privacy\TicketPrivacy::policy(),
        ));

        $c->set(Infrastructure\Schema\Migrator::class, static fn(Container $c) => new Infrastructure\Schema\Migrator(
            $c->get(Logger::class),
        ));
        $c->set(Domain\Ticket\TokenFactory::class, static fn() => new Domain\Ticket\TokenFactory());
        $c->set(Infrastructure\Storage\TicketRepository::class, static fn(Container $c) => new Infrastructure\Storage\TicketRepository(
            $c->get(Domain\Ticket\TokenFactory::class),
        ));
        $c->set(Infrastructure\Storage\ScanRepository::class, static fn() => new Infrastructure\Storage\ScanRepository());
        $c->set(Infrastructure\Privacy\TicketPrivacy::class, static fn(Container $c) => new Infrastructure\Privacy\TicketPrivacy(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Storage\ScanRepository::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\Storage\StaffKeyRepository::class, static fn() => new Infrastructure\Storage\StaffKeyRepository());
        $c->set(Domain\CheckIn\CheckIn::class, static fn(Container $c) => new Domain\CheckIn\CheckIn(
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Storage\ScanRepository::class),
        ));
        $c->set(Infrastructure\Product\ProductTickets::class, static fn() => new Infrastructure\Product\ProductTickets());
        $c->set(Domain\Issuance\Planner::class, static fn() => new Domain\Issuance\Planner());
        $c->set(Infrastructure\Issuance\TicketSync::class, static fn(Container $c) => new Infrastructure\Issuance\TicketSync(
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Product\ProductTickets::class),
            $c->get(Domain\Issuance\Planner::class),
            $c->get(Logger::class),
            $c->get(Infrastructure\Delivery\Mail\TicketMailer::class),
        ));
        $c->set(Infrastructure\Delivery\Mail\TicketMailer::class, static fn(Container $c) => new Infrastructure\Delivery\Mail\TicketMailer(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Domain\Qr\QrEncoder::class),
            $c->get(Infrastructure\Delivery\TicketPdf::class),
            $c->get(Frontend\TemplateLoader::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\WooCommerce\OrderEvents::class, static fn(Container $c) => new Infrastructure\WooCommerce\OrderEvents(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Issuance\TicketSync::class),
        ));
        $c->set(Infrastructure\Issuance\SelfCheck::class, static fn(Container $c) => new Infrastructure\Issuance\SelfCheck(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Issuance\TicketSync::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\Issuance\IssuanceHealth::class, static fn(Container $c) => new Infrastructure\Issuance\IssuanceHealth(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
        ));
        $c->set(Admin\OrderTicketsBox::class, static fn(Container $c) => new Admin\OrderTicketsBox(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(AdminUi::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Issuance\TicketSync::class),
            $c->get(Infrastructure\Product\ProductTickets::class),
            $c->get(Admin\TicketActions::class),
        ));
        $c->set(Admin\TicketActions::class, static fn(Container $c) => new Admin\TicketActions(
            $c->get(Infrastructure\Issuance\TicketSync::class),
            $c->get(Infrastructure\Delivery\Mail\TicketMailer::class),
        ));
        $c->set(Admin\TestTicket::class, static fn(Container $c) => new Admin\TestTicket(
            $c->get(Infrastructure\Product\ProductTickets::class),
        ));
        $c->set(Admin\CsvExport::class, static fn(Container $c) => new Admin\CsvExport(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Storage\ScanRepository::class),
            $c->get(Infrastructure\Storage\StaffKeyRepository::class),
        ));
        $c->set(Admin\TicketsTab::class, static fn(Container $c) => new Admin\TicketsTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Storage\ScanRepository::class),
            $c->get(Admin\TicketActions::class),
            $c->get(Admin\TestTicket::class),
            $c->get(Admin\CsvExport::class),
            $c->get(Domain\Qr\QrEncoder::class),
        ));
        $c->set(Admin\AttendanceTab::class, static fn(Container $c) => new Admin\AttendanceTab(
            $c->get(Infrastructure\Storage\TicketRepository::class),
        ));
        $c->set(Admin\StaffTab::class, static fn(Container $c) => new Admin\StaffTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\StaffKeyRepository::class),
            $c->get(Domain\Qr\QrEncoder::class),
        ));
        $c->set(Admin\SettingsTab::class, static fn() => new Admin\SettingsTab());
        $c->set(Admin\OrderBulkSend::class, static fn(Container $c) => new Admin\OrderBulkSend(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Delivery\Mail\TicketMailer::class),
        ));
        $c->set(Admin\ProductPanel::class, static fn(Container $c) => new Admin\ProductPanel(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Product\ProductTickets::class),
        ));
        $c->set(Admin\ProductList::class, static fn(Container $c) => new Admin\ProductList(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Product\ProductTickets::class),
        ));
        $c->set(Admin\SettingsPage::class, static fn(Container $c) => new Admin\SettingsPage(
            $c->get(PluginInfo::class),
            $c->get(AdminUi::class),
            $c->get(SafeMode::class),
            $c->get(Diagnostics::class),
            $c->get(Admin\TicketsTab::class),
            $c->get(Admin\AttendanceTab::class),
            $c->get(Admin\StaffTab::class),
            $c->get(Admin\SettingsTab::class),
        ));
        $c->set(Frontend\TemplateLoader::class, static fn(Container $c) => new Frontend\TemplateLoader(
            $c->get(PluginInfo::class),
        ));
        $c->set(Domain\Qr\QrEncoder::class, static fn() => new Infrastructure\Qr\ChillerlanQrEncoder());
        $c->set(Infrastructure\Delivery\Throttle::class, static fn() => new Infrastructure\Delivery\Throttle());
        $c->set(Infrastructure\Delivery\TicketPdf::class, static fn(Container $c) => new Infrastructure\Delivery\TicketPdf(
            $c->get(PluginInfo::class),
            $c->get(Domain\Qr\QrEncoder::class),
            $c->get(Frontend\TemplateLoader::class),
        ));
        $c->set(Frontend\TicketPage::class, static fn(Container $c) => new Frontend\TicketPage(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Domain\Qr\QrEncoder::class),
            $c->get(Frontend\TemplateLoader::class),
            $c->get(Infrastructure\Delivery\Throttle::class),
            $c->get(Infrastructure\Delivery\TicketPdf::class),
            $c->get(Infrastructure\CheckIn\AccessResolver::class),
            $c->get(Infrastructure\CheckIn\Gate::class),
            $c->get(Infrastructure\CheckIn\ScanLimiter::class),
        ));
        $c->set(Frontend\CustomerTickets::class, static fn(Container $c) => new Frontend\CustomerTickets(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Frontend\TemplateLoader::class),
        ));
        $c->set(Infrastructure\CheckIn\ScanLimiter::class, static fn() => new Infrastructure\CheckIn\ScanLimiter());
        $c->set(Infrastructure\CheckIn\AccessResolver::class, static fn(Container $c) => new Infrastructure\CheckIn\AccessResolver(
            $c->get(Infrastructure\Storage\StaffKeyRepository::class),
        ));
        $c->set(Infrastructure\CheckIn\Gate::class, static fn(Container $c) => new Infrastructure\CheckIn\Gate(
            $c->get(Domain\CheckIn\CheckIn::class),
            $c->get(Infrastructure\Storage\TicketRepository::class),
            $c->get(Infrastructure\Storage\ScanRepository::class),
            $c->get(Infrastructure\CheckIn\ScanLimiter::class),
        ));
        $c->set(Api\CheckInController::class, static fn(Container $c) => new Api\CheckInController(
            $c->get(Infrastructure\CheckIn\AccessResolver::class),
            $c->get(Infrastructure\CheckIn\Gate::class),
            $c->get(Infrastructure\CheckIn\ScanLimiter::class),
            $c->get(Logger::class),
        ));
        $c->set(Frontend\ScannerPage::class, static fn(Container $c) => new Frontend\ScannerPage(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Frontend\TemplateLoader::class),
            $c->get(Infrastructure\CheckIn\AccessResolver::class),
        ));
        $c->set(Api\StatusController::class, static fn(Container $c) => new Api\StatusController(
            $c->get(PluginInfo::class),
            $c->get(SafeMode::class),
            $c->get(DebugMode::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\WooCommerce\Compatibility::class, static fn(Container $c) => new Infrastructure\WooCommerce\Compatibility(
            $c->get(PluginInfo::class),
        ));

        return $c;
    }

    /**
     * @return list<class-string<Module>>
     */
    public static function modules(PluginInfo $info): array
    {
        return [
            ...Kernel::modules($info),
            Infrastructure\Schema\Migrator::class,
            Infrastructure\WooCommerce\Compatibility::class,
            Admin\SettingsPage::class,
            Infrastructure\Delivery\Mail\TicketMailer::class,
            Infrastructure\WooCommerce\OrderEvents::class,
            Infrastructure\Issuance\SelfCheck::class,
            Infrastructure\Issuance\IssuanceHealth::class,
            Infrastructure\Privacy\TicketPrivacy::class,
            Admin\OrderTicketsBox::class,
            Admin\OrderBulkSend::class,
            Admin\TicketsTab::class,
            Admin\StaffTab::class,
            Admin\CsvExport::class,
            Admin\ProductPanel::class,
            Admin\ProductList::class,
            Api\StatusController::class,
            Api\CheckInController::class,
            Frontend\ScannerPage::class,
            Frontend\TicketPage::class,
            Frontend\CustomerTickets::class,
        ];
    }
}
