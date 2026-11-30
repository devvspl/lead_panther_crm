<?php

namespace Tests\Feature;

use App\Support\{Utf8Text, TextEncodingInspector};
use App\Services\{TextEncodingRepairService, MetaAdAccountService};
use App\Models\{User, Organization, Client, Project, Lead, LeadSource};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http, Storage};
use Livewire\Livewire;
use Tests\TestCase;

class EncodingAuditTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 'English हिन्दी मराठी ગુજરાતી বাংলা தமிழ் తెలుగు ಕನ್ನಡ മലയാളം ਪੰਜਾਬੀ اردو 😀 café O’Connor ₹ & < >';

    public function test_unicode_is_preserved_by_file_decoding_cells_json_and_html(): void
    {
        $this->assertSame(self::TEXT, Utf8Text::cell(self::TEXT));
        foreach (['UTF-8' => "\xEF\xBB\xBF", 'UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF", 'UTF-32LE' => "\xFF\xFE\x00\x00", 'UTF-32BE' => "\x00\x00\xFE\xFF"] as $encoding => $bom) {
            $this->assertSame(self::TEXT, Utf8Text::decodeFile($bom.mb_convert_encoding(self::TEXT, $encoding, 'UTF-8')));
        }
        $this->assertSame(self::TEXT, response()->json(['text' => self::TEXT])->getData(true)['text']);
        $this->assertSame(self::TEXT, html_entity_decode(e(self::TEXT), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->assertSame([], TextEncodingInspector::flags(self::TEXT));
        $this->assertNull(TextEncodingInspector::proposal(self::TEXT));
    }

    public function test_invalid_bytes_are_rejected_instead_of_replaced_or_guessed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Utf8Text::decodeFile("Andr\xE9");
    }

    public function test_truncated_utf16_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Utf8Text::decodeFile("\xFF\xFE\x41");
    }

    public function test_csv_quotes_boms_multiline_fields_and_unicode_round_trip(): void
    {
        $file = tmpfile();
        try {
            fwrite($file, "\xEF\xBB\xBFName,Note\n\"".self::TEXT."\",\"Line 1\nLine 2\"\n");
            $rows = Utf8Text::csvRows(stream_get_meta_data($file)['uri']);
            $this->assertSame(['Name', 'Note'], $rows[0]);
            $this->assertSame([self::TEXT, "Line 1\nLine 2"], $rows[1]);
            ftruncate($file, 0); rewind($file);
            fwrite($file, "\xFF\xFE".mb_convert_encoding("Name\tNote\n".self::TEXT."\tHello\n", 'UTF-16LE', 'UTF-8'));
            $this->assertSame([self::TEXT, 'Hello'], Utf8Text::csvRows(stream_get_meta_data($file)['uri'])[1]);
        } finally { fclose($file); }
    }

    public function test_reversible_real_campaign_fixture_and_lossy_characters_are_distinguished(): void
    {
        // Actual affected campaign #441, with customer-identifying lead fixtures excluded.
        $before = "LP Real Estate - 2026 \u{00E2}\u{20AC}\u{201C} NCR2";
        $this->assertSame('LP Real Estate - 2026 – NCR2', TextEncodingInspector::proposal($before));
        $encoded = mb_convert_encoding('हिन्दी 😀 café •', 'UTF-8', 'Windows-1252');
        $this->assertSame('हिन्दी 😀 café •', TextEncodingInspector::proposal($encoded));
        $this->assertNull(TextEncodingInspector::proposal("Lost \u{FFFD} character"));
        $this->assertSame(['replacement_character'], TextEncodingInspector::flags("Lost \u{FFFD} character"));
    }

    public function test_meta_api_preserves_unicode_and_rejects_invalid_utf8_json(): void
    {
        Http::fakeSequence()->push(['data' => [['id' => '1', 'name' => self::TEXT]]])->push('{"name":"bad'."\xFF".'"}', 200);
        $service = app(MetaAdAccountService::class);
        $this->assertSame(self::TEXT, $service->get('act_1/campaigns', 'test-token')['data'][0]['name']);
        $this->expectException(\UnexpectedValueException::class);
        $service->get('act_1/campaigns', 'test-token');
    }

    public function test_webhook_logging_preserves_unicode_and_rejects_invalid_bytes_before_storage(): void
    {
        $logger = new class {
            use \App\Traits\LogsWebhookPayload;
            public function record($account, $request) { return $this->logWebhookPayload($account, $request); }
        };
        $account = \App\Models\PortalAccount::create(['name' => 'Unicode webhook', 'type' => 'meta', 'status' => 'active']);
        $request = \Illuminate\Http\Request::create('/webhook', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['name' => self::TEXT], JSON_THROW_ON_ERROR));
        $log = $logger->record($account, $request);
        $this->assertSame(self::TEXT, json_decode($log->payload, true)['name']);
        $bad = \Illuminate\Http\Request::create('/webhook', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"name":"'."\xFF".'"}');
        try { $logger->record($account, $bad); $this->fail('Invalid webhook bytes should be rejected'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('payload', $e->errors()); }
        $this->assertDatabaseCount('webhook_logs', 1);
    }

    public function test_lead_csv_import_stores_multilingual_names_without_corruption(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['status' => 'active']); $admin->assignRole('Super Admin');
        $org = Organization::create(['name' => 'Unicode Org']);
        $client = Client::create(['organization_id' => $org->id, 'name' => 'Unicode Client']);
        $project = Project::create(['client_id' => $client->id, 'name' => 'Unicode Project']);
        $source = LeadSource::create(['name' => 'Unicode CSV']);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('unicode.csv', "\xEF\xBB\xBFName,Mobile,Email\n\"".self::TEXT."\",919876543210,unicode@example.com\n");
        Livewire::actingAs($admin)->test(\App\Livewire\Leads\BulkLeadUpload::class)->set('file', $file)
            ->assertHasNoErrors()->set('projectId', $project->id)->set('leadSourceId', $source->id)
            ->call('processBatch')->assertSet('step', 3);
        $this->assertDatabaseHas('leads', ['name' => self::TEXT]);
    }

    private function reviewedFixture(): array
    {
        $before = 'Test '.mb_convert_encoding('हिन्दी •', 'UTF-8', 'Windows-1252');
        $lead = Lead::factory()->create(['name' => $before, 'lead_source_id' => LeadSource::create(['name' => 'Encoding test'])->id, 'status' => 'new', 'current_stage' => 'new']);
        $after = TextEncodingInspector::proposal($before);
        return [
            ['database_fingerprint' => TextEncodingRepairService::databaseFingerprint(), 'findings' => [[
                'table' => 'leads', 'column' => 'name', 'key' => 'id', 'id' => $lead->id, 'sha256' => hash('sha256', $before),
                'review' => Crypt::encryptString(json_encode(['before' => $before, 'after' => $after], JSON_THROW_ON_ERROR)),
            ]]], ['leads.name.'.$lead->id], $lead, $before, $after,
        ];
    }

    public function test_reviewed_repair_backs_up_read_back_verifies_and_preserves_relationships(): void
    {
        Storage::fake('local');
        [$report, $plan, $lead, $before, $after] = $this->reviewedFixture();
        $service = app(TextEncodingRepairService::class);
        $this->assertSame(['dry_run' => true, 'cells' => 1], $service->apply($report, $plan));
        $this->assertSame($before, $lead->fresh()->name);
        $original = (array) DB::table('leads')->where('id', $lead->id)->first();
        $result = $service->apply($report, $plan, true);
        $this->assertTrue($result['verified']);
        $this->assertSame($after, $lead->fresh()->name);
        $backup = json_decode(Crypt::decryptString(Storage::disk('local')->get($result['backup'])), true);
        $this->assertSame($before, $backup['repairs'][0]['before']);
        $this->assertSame(array_diff_key($original, ['name' => 1]), array_diff_key((array) DB::table('leads')->where('id', $lead->id)->first(), ['name' => 1]));
    }

    public function test_changed_records_are_not_overwritten(): void
    {
        Storage::fake('local');
        [$report, $plan, $lead] = $this->reviewedFixture();
        DB::table('leads')->where('id', $lead->id)->update(['name' => 'User edited']);
        try { app(TextEncodingRepairService::class)->apply($report, $plan, true); $this->fail('Expected a conflict'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('changed since', $e->getMessage()); }
        $this->assertSame('User edited', $lead->fresh()->name);
        $this->assertSame([], Storage::disk('local')->allFiles('encoding-audit'));
    }

    public function test_excel_and_csv_exports_preserve_unicode(): void
    {
        $export = new \App\Exports\BaseStyledExport(data: collect([['name' => self::TEXT]]), title: 'Unicode', headings: ['Name'], columns: ['name']);
        $csv = \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::CSV);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString(self::TEXT, $csv);
        $bytes = \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $file = tmpfile();
        try {
            fwrite($file, $bytes);
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load(stream_get_meta_data($file)['uri']);
            $this->assertStringContainsString(self::TEXT, json_encode($sheet->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE));
        } finally { fclose($file); }
    }
}
