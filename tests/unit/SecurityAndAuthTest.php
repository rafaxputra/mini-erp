<?php

use App\Libraries\PriceAuthService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Filters;
use Config\Routing;

/**
 * @internal
 */
final class SecurityAndAuthTest extends CIUnitTestCase
{
    public function testSecurityFiltersEnabled(): void
    {
        $filters = new Filters();
        $this->assertContains('csrf', $filters->globals['before']);
        $this->assertContains('secureheaders', $filters->globals['after']);
    }

    public function testAutoRoutingDisabled(): void
    {
        $routing = new Routing();
        $this->assertFalse($routing->autoRoute);
    }

    public function testPriceAuthRejectsNonSixDigitInputs(): void
    {
        $svc = new PriceAuthService();
        $this->assertFalse($svc->verifyCode(''));
        $this->assertFalse($svc->verifyCode('12345'));
        $this->assertFalse($svc->verifyCode('1234567'));
        $this->assertFalse($svc->verifyCode('abcdef'));
        $this->assertFalse($svc->verifyCode('12ab56'));
    }

    public function testLabelHelperCoversAllDeliveryStatuses(): void
    {
        helper('label');
        $this->assertSame('Terjadwal', status_label('scheduled'));
        $this->assertSame('Dalam Pengiriman', status_label('shipping'));
        $this->assertSame('Terkirim', status_label('delivered'));
        $this->assertSame('Dibatalkan', status_label('cancelled'));
    }
}
