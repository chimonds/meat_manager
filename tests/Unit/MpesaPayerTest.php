<?php

namespace Tests\Unit;

use App\Support\MpesaStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Who made an M-Pesa payment, read from the Details the statement gives it. */
class MpesaPayerTest extends TestCase
{
    /** @return array<string, array{string, array{key: string, name: string, phone: string}}> */
    public static function details(): array
    {
        return [
            'till payment' => ['Merchant Payment from - 254741***030 jane wanjiku', ['key' => '254741***030|jane wanjiku', 'name' => 'Jane Wanjiku', 'phone' => '254741***030']],
            'online till payment' => ['Merchant Payment Online from - 254702***444 PETER OTIENO', ['key' => '254702***444|peter otieno', 'name' => 'Peter Otieno', 'phone' => '254702***444']],
            'phone starting with 0' => ['Merchant Payment from - 0741***386 JOHN  KAMAU', ['key' => '254741***386|john kamau', 'name' => 'John Kamau', 'phone' => '254741***386']],
            'pay bill with account' => ['Pay Bill from 2547******12 - Jane Doe Acc. 42', ['key' => '2547******12|jane doe', 'name' => 'Jane Doe', 'phone' => '2547******12']],
            'full statement' => ['Merchant Payment from 0708***721 - JANE AKINYI WANJIKU', ['key' => '254708***721|jane wanjiku', 'name' => 'Jane Akinyi Wanjiku', 'phone' => '254708***721']],
            'overdraft payment' => ['Merchant Payment with OD from 7816730 - PETER  OTIENO', ['key' => '7816730|peter otieno', 'name' => 'Peter Otieno', 'phone' => '7816730']],
            'paid from a bank app' => ['Business Buy Goods by 4165147 - KCB PAYMENTS via API REF 254714***566 - MARY NJERI', ['key' => '254714***566|mary njeri', 'name' => 'Mary Njeri', 'phone' => '254714***566']],
            'business payment' => ['Business Buy Goods by 901670 - Bonga Everywhere Services via API REF LipaNaBonga!1800489!', ['key' => '|bonga services', 'name' => 'Bonga Everywhere Services', 'phone' => '']],
        ];
    }

    /** @param  array{key: string, name: string, phone: string}  $expected */
    #[DataProvider('details')]
    public function test_the_payer_is_read_from_the_details(string $details, array $expected): void
    {
        $this->assertSame($expected, MpesaStatement::payer($details));
    }

    public function test_the_same_person_matches_with_or_without_a_middle_name(): void
    {
        $this->assertSame(
            MpesaStatement::payer('Merchant Payment from - 254741***030 catherine mathias')['key'],
            MpesaStatement::payer('Merchant Payment from 254741***030 - catherine mbenya mathias')['key'],
        );
    }

    public function test_the_same_person_matches_whatever_capitals_and_phone_form_are_used(): void
    {
        $this->assertSame(
            MpesaStatement::payer('Merchant Payment from - 254741***386 john kamau')['key'],
            MpesaStatement::payer('Merchant Payment from - 0741***386 JOHN KAMAU')['key'],
        );
    }
}
