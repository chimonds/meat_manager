<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The M-Pesa page. The fixture is a statement saved by Excel with the password 690571: title rows,
 * then the table on a "Merchant Account" sheet behind a "Summary" sheet, with three transactions and the
 * charge M-Pesa took on the first one, which has the same receipt number as the payment.
 */
class MpesaUploadTest extends TestCase
{
    use RefreshDatabase;

    private function statement(): UploadedFile
    {
        return new UploadedFile(base_path('tests/fixtures/mpesa-statement.xlsx'), 'MPESA_Statement.xlsx', null, null, true);
    }

    private function upload(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->create())
            ->post('/api/mpesa/upload', ['file' => $this->statement()], ['Accept' => 'application/json']);
    }

    public function test_the_merchant_account_sheet_of_a_password_protected_statement_is_saved(): void
    {
        $this->upload()->assertOk()->assertExactJson(['found' => 4, 'added' => 4, 'skipped' => 0]);

        $rows = DB::table('mpesa_transactions')->orderBy('receipt_no')->orderByDesc('paid_in')->get();
        $this->assertSame(['TL1AAA0001', 'TL1AAA0001', 'TL1AAA0002', 'TL1AAA0003'], $rows->pluck('receipt_no')->all());

        $first = $rows[0];
        $this->assertSame('2026-12-01 08:15:22', $first->completion_time);
        $this->assertSame('Pay Bill from 2547******12 - Jane Doe Acc. 42', $first->details);
        $this->assertSame('Completed', $first->transaction_status);
        $this->assertEquals(1500, $first->paid_in);
        $this->assertEquals(0, $first->withdrawn);
        $this->assertSame('Pay Bill Online', $first->transaction_type);

        $this->assertSame('Pay merchant Charge', $rows[1]->details, 'The charge on a payment is kept beside it.');
        $this->assertEquals(6.43, $rows[1]->withdrawn);
        $this->assertEquals(30, $rows[2]->withdrawn, 'Withdrawn amounts are kept as positive numbers.');
        $this->assertSame('2026-12-02 12:00:00', $rows[3]->completion_time, 'A completion time stored as an Excel date.');
    }

    public function test_a_full_statement_without_a_password_is_saved_too(): void
    {
        $file = new UploadedFile(base_path('tests/fixtures/mpesa-full-statement.xlsx'), 'Statement_All_Transactions.xlsx', null, null, true);

        $this->actingAs(User::factory()->create())
            ->post('/api/mpesa/upload', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertExactJson(['found' => 4, 'added' => 4, 'skipped' => 0]);

        $rows = DB::table('mpesa_transactions')->orderBy('receipt_no')->orderByDesc('paid_in')->get();
        $this->assertSame(['TF1AAA0001', 'TF1AAA0001', 'TF1AAA0002', 'TF1AAA0003'], $rows->pluck('receipt_no')->all());
        $this->assertSame('2026-12-13 19:35:37', $rows[0]->completion_time);
        $this->assertEquals(1180, $rows[0]->paid_in);
        $this->assertEquals(6.49, $rows[1]->withdrawn);
        $this->assertSame('Customer Merchant Payment', $rows[0]->transaction_type);
    }

    public function test_uploading_the_same_statement_again_adds_nothing(): void
    {
        $this->upload()->assertOk();

        $this->upload()->assertOk()->assertExactJson(['found' => 4, 'added' => 0, 'skipped' => 4]);
        $this->assertSame(4, DB::table('mpesa_transactions')->count());
    }

    private function rememberedPassword(): ?string
    {
        return app(DocumentStore::class)->find('settings', 'mpesa')['password'] ?? null;
    }

    public function test_the_password_typed_with_the_upload_is_used_and_remembered(): void
    {
        app(DocumentStore::class)->set('settings', 'mpesa', ['password' => '12345', 'at' => 1]);

        $this->actingAs(User::factory()->create())
            ->post('/api/mpesa/upload', ['file' => $this->statement(), 'password' => ' 690571 '], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('added', 4);

        $this->assertSame('690571', $this->rememberedPassword());
    }

    public function test_a_wrong_password_is_not_remembered(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/api/mpesa/upload', ['file' => $this->statement(), 'password' => '11111'], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertNull($this->rememberedPassword());
    }

    public function test_a_statement_without_a_password_does_not_change_the_remembered_one(): void
    {
        app(DocumentStore::class)->set('settings', 'mpesa', ['password' => '690571', 'at' => 1]);
        $file = new UploadedFile(base_path('tests/fixtures/mpesa-full-statement.xlsx'), 'Statement_All_Transactions.xlsx', null, null, true);

        $this->actingAs(User::factory()->create())
            ->post('/api/mpesa/upload', ['file' => $file, 'password' => 'anything'], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertSame('690571', $this->rememberedPassword());
    }

    public function test_without_a_password_typed_the_last_one_used_opens_the_statement(): void
    {
        app(DocumentStore::class)->set('settings', 'mpesa', ['password' => '12345', 'at' => 1]);

        $this->upload()->assertUnprocessable()
            ->assertJsonPath('message', 'The statement password is wrong. Type the right one in the password box and upload again.');
        $this->assertSame(0, DB::table('mpesa_transactions')->count());
    }

    public function test_a_file_that_is_not_a_workbook_is_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/api/mpesa/upload', ['file' => UploadedFile::fake()->createWithContent('notes.xlsx', 'not a workbook')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'This is not an Excel workbook.');
    }

    public function test_people_who_can_only_view_payments_can_see_but_not_upload(): void
    {
        $this->upload()->assertOk();
        $viewer = User::factory()->role('b-viewer')->create();

        $this->upload($viewer)->assertForbidden();
        $this->actingAs($viewer)->getJson('/api/mpesa')->assertOk()->assertJsonCount(4);
    }

    public function test_people_without_access_to_payments_cannot_see_the_transactions(): void
    {
        $this->actingAs(User::factory()->role('b-none')->create())->getJson('/api/mpesa')->assertForbidden();
    }

    public function test_the_list_is_narrowed_to_the_dates_chosen_newest_first(): void
    {
        $this->upload()->assertOk();

        $this->getJson('/api/mpesa?from=2026-12-01&to=2026-12-01')->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.receiptNo', 'TL1AAA0002')
            ->assertJsonPath('1.receiptNo', 'TL1AAA0001')
            ->assertJsonPath('1.paidIn', 1500)
            ->assertJsonPath('1.transactionType', 'Pay Bill Online')
            ->assertJsonPath('1.payer', ['key' => '2547******12|jane doe', 'name' => 'Jane Doe', 'phone' => '2547******12'])
            ->assertJsonPath('2.withdrawn', 6.43);
    }
}
