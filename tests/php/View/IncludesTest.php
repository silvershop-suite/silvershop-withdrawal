<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\View;

use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\Model\ArrayData;
use SilverStripe\ORM\FieldType\DBDatetime;
use Symfony\Component\Yaml\Yaml;

/**
 * The pieces a site puts in its own templates, and the languages.
 */
class IncludesTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('nl_NL');
        DBDatetime::set_mock_now('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    public function testFooterLink(): void
    {
        $html = $this->render('WithdrawalFooterLink');

        $this->assertStringContainsString('href="/withdraw"', $html);
        $this->assertStringContainsString('>Mijn aankoop ongedaan maken</a>', $html);
    }

    public function testButton(): void
    {
        $order = Order::create();
        $order->update(['Status' => 'Sent', 'Placed' => '2026-12-01', 'DeliveredAt' => '2026-12-07 10:00:00']);
        $order->write();
        $item = OrderItem::create();
        $item->OrderID = $order->ID;
        $item->write();

        $html = $this->render('WithdrawalButton', $order);
        $this->assertStringContainsString('href="' . $order->WithdrawalLink() . '"', $html);
        $this->assertStringContainsString('Mijn aankoop ongedaan maken', $html);
        $this->assertStringContainsString('Herroepen kan tot en met maandag 21 december 2026.', $html);
        $this->assertStringNotContainsString('<style', $html);

        $order->Status = 'AdminCancelled';
        $order->write();
        $html = $this->render('WithdrawalButton', $order);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('eannuleerd', $html);

        $this->assertSame('', trim($this->render('WithdrawalButton')), 'Without an order: nothing');
        $this->assertSame('', trim($this->render('WithdrawalButton', Order::create())), 'A cart: nothing');
    }

    public function testNoticeLinksToTheOrderOrToTheStartPage(): void
    {
        $this->assertStringContainsString('href="/withdraw"', $this->render('WithdrawalNotice'));
        $order = Order::create();
        $order->write();
        $this->assertStringContainsString('/withdraw/' . $order->ID . '"', $this->render('WithdrawalNotice', $order));
    }

    public function testSixLanguagesWithTheSameKeysAndValues(): void
    {
        $english = $this->entries('en');
        $this->assertNotEmpty($english);
        foreach (['nl', 'de', 'fr', 'it', 'es'] as $language) {
            $entries = $this->entries($language);
            $this->assertSame(array_keys($english), array_keys($entries), $language);
            foreach ($entries as $key => $text) {
                $this->assertNotSame('', trim($text), $language . ' ' . $key);
                $this->assertSame($this->placeholders($english[$key]), $this->placeholders($text), $language . $key);
            }
        }
    }

    private function render(string $include, ?Order $order = null): string
    {
        return (string) ArrayData::create(['Order' => $order])
            ->renderWith(['type' => 'Includes', 'SilverShop\\Withdrawal\\' . $include]);
    }

    /**
     * @return array<string, string>
     */
    private function entries(string $language): array
    {
        $entries = [];
        $file = dirname(__DIR__, 3) . '/lang/' . $language . '.yml';
        foreach (Yaml::parseFile($file)[$language] as $class => $texts) {
            foreach ($texts as $key => $text) {
                $entries[$class . '.' . $key] = (string) $text;
            }
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/\{\w+\}/', $text, $matches);
        $names = $matches[0];
        sort($names);

        return $names;
    }
}
