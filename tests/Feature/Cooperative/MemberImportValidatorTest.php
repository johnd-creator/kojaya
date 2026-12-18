<?php

namespace Tests\Feature\Cooperative;

use App\Models\AuditLog;
use App\Models\CooperativeContributionType;
use App\Models\CooperativeMember;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Cooperative\ImportRowResult;
use App\Services\Cooperative\ImportValidationError;
use App\Services\Cooperative\MemberImportValidator;
use App\Services\Security\PiiCryptoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberImportValidatorTest extends TestCase
{
    use RefreshDatabase;

    private MemberImportValidator $validator;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new MemberImportValidator(app(PiiCryptoService::class));
        $this->organization = Organization::factory()->create(['code' => 'KOP-001']);
    }

    /**
     * Helper to generate a valid canonical 12-column row.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validRow(array $overrides = []): array
    {
        return array_merge([
            'member_number' => 'KOP-001',
            'full_name' => 'Ahmad Pratama',
            'email' => 'ahmad.pratama.dummy@example.com',
            'phone_number' => '081234560001',
            'identity_number' => '3171012301900001',
            'gender' => 'L',
            'company_code' => 'IP',
            'employee_number' => null,
            'address' => 'Jl. Merdeka No. 10, Jakarta Pusat',
            'membership_type' => 'AB',
            'join_date' => '2026-06-01',
            'notes' => 'Catatan anggota aktif',
        ], $overrides);
    }

    /**
     * Convert array of rows to CSV string.
     *
     * @param  list<string>  $headers
     * @param  list<array<int|string, mixed>>  $rows
     */
    private function toCsv(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            if (array_is_list($row)) {
                fputcsv($fp, $row);
            } else {
                $line = [];
                foreach ($headers as $col) {
                    $line[] = $row[$col] ?? '';
                }
                fputcsv($fp, $line);
            }
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv ?: '';
    }

    public function test_exact_canonical_headers_pass(): void
    {
        $csv = $this->toCsv(MemberImportValidator::CANONICAL_HEADERS, [
            $this->validRow(),
        ]);

        $result = $this->validator->validate($csv, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->headerValid);
        $this->assertTrue($result->valid);
        $this->assertSame(1, $result->totalRows);
        $this->assertSame(1, $result->validRows);
        $this->assertSame(0, $result->invalidRows);
        $this->assertCount(0, $result->errors);
    }

    public function test_headers_fail_when_missing_columns(): void
    {
        $headers = MemberImportValidator::CANONICAL_HEADERS;
        array_pop($headers); // 11 columns

        $csv = $this->toCsv($headers, [
            ['KOP-001', 'Ahmad', 'ahmad@example.com', '081234560001', '3171012301900001', 'L', 'IP', '', 'Jl. Merdeka', 'AB', '2026-06-01'],
        ]);

        $result = $this->validator->validate($csv);

        $this->assertFalse($result->headerValid);
        $this->assertFalse($result->valid);
        $this->assertSame(0, $result->totalRows);
        $this->assertSame(MemberImportValidator::CODE_INVALID_HEADER, $result->errors[0]->code);
        $this->assertSame(ImportValidationError::SEVERITY_FATAL, $result->errors[0]->severity);
    }

    public function test_headers_fail_when_extra_or_system_columns_present(): void
    {
        $headers = array_merge(MemberImportValidator::CANONICAL_HEADERS, ['user_id']);

        $csv = $this->toCsv($headers, [
            array_merge(array_values($this->validRow()), [123]),
        ]);

        $result = $this->validator->validate($csv);

        $this->assertFalse($result->headerValid);
        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_HEADER, $result->errors[0]->code);
    }

    public function test_headers_fail_when_reordered(): void
    {
        $headers = MemberImportValidator::CANONICAL_HEADERS;
        // Swap first two columns
        $temp = $headers[0];
        $headers[0] = $headers[1];
        $headers[1] = $temp;

        $csv = $this->toCsv($headers, []);

        $result = $this->validator->validate($csv);

        $this->assertFalse($result->headerValid);
        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_HEADER, $result->errors[0]->code);
    }

    public function test_headers_fail_when_duplicate_columns_exist(): void
    {
        $headers = MemberImportValidator::CANONICAL_HEADERS;
        $headers[1] = 'member_number'; // duplicate member_number

        $csv = $this->toCsv($headers, []);

        $result = $this->validator->validate($csv);

        $this->assertFalse($result->headerValid);
        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_HEADER, $result->errors[0]->code);
    }

    public function test_headers_fail_when_fuzzy_or_unnamed_columns_present(): void
    {
        $headers = MemberImportValidator::CANONICAL_HEADERS;
        $headers[0] = 'Member Number'; // fuzzy variation

        $csv = $this->toCsv($headers, []);

        $result = $this->validator->validate($csv);

        $this->assertFalse($result->headerValid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_HEADER, $result->errors[0]->code);
    }

    public function test_valid_row_normalizes_12_canonical_keys(): void
    {
        $rows = [
            $this->validRow([
                'member_number' => '  kop-042  ',
                'full_name' => '  Budi   Santoso  ',
                'email' => '  Budi.Santoso@Example.COM  ',
                'phone_number' => '+62 812-3456-7890',
                'identity_number' => '  3171012301900001  ',
                'gender' => '  l  ',
                'company_code' => '  cdb  ',
                'employee_number' => null,
                'address' => "  Jl. Sudirman No. 45 \n Blok B  ",
                'membership_type' => '  alb  ',
                'join_date' => '  2026-06-01  ',
                'notes' => '  Catatan penting  ',
            ]),
        ];

        $result = $this->validator->validateRows($rows, MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->valid);
        $this->assertSame(1, $result->totalRows);
        $this->assertSame(1, $result->validRows);

        $row = $result->rows[0];
        $this->assertTrue($row->valid);
        $this->assertTrue($row->persistable);
        $this->assertFalse($row->manualReviewRequired);
        $this->assertFalse($row->memberNumberGenerationRequired);

        $norm = $row->normalizedData;
        $this->assertSame('KOP-042', $norm['member_number']);
        $this->assertSame('Budi   Santoso', $norm['full_name']);
        $this->assertSame('budi.santoso@example.com', $norm['email']);
        $this->assertSame('081234567890', $norm['phone_number']);
        $this->assertSame('3171012301900001', $norm['identity_number']);
        $this->assertSame('L', $norm['gender']);
        $this->assertSame('CDB', $norm['company_code']);
        $this->assertNull($norm['employee_number']);
        $this->assertSame("Jl. Sudirman No. 45 \n Blok B", $norm['address']);
        $this->assertSame('ALB', $norm['membership_type']);
        $this->assertSame('2026-06-01', $norm['join_date']);
        $this->assertSame('Catatan penting', $norm['notes']);
    }

    public function test_required_field_validations(): void
    {
        $row = $this->validRow([
            'full_name' => '   ',
            'email' => '',
            'phone_number' => '',
            'identity_number' => '',
            'gender' => '',
            'company_code' => '',
            'address' => '',
        ]);

        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $rowErrors = $result->rows[0]->errors;
        $codes = array_map(fn (ImportValidationError $e) => $e->code, $rowErrors);
        $fields = array_map(fn (ImportValidationError $e) => $e->field, $rowErrors);

        $this->assertContains(MemberImportValidator::CODE_MISSING_REQUIRED_FIELD, $codes);
        $this->assertContains('full_name', $fields);
        $this->assertContains('email', $fields);
        $this->assertContains('phone_number', $fields);
        $this->assertContains('identity_number', $fields);
        $this->assertContains('gender', $fields);
        $this->assertContains('company_code', $fields);
        $this->assertContains('address', $fields);
    }

    public function test_email_normalization_and_syntactic_validation(): void
    {
        // Invalid email
        $row = $this->validRow(['email' => 'not-an-email']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $result->rows[0]->errors[0]->code);
        $this->assertSame('email', $result->rows[0]->errors[0]->field);
    }

    public function test_phone_number_formats(): void
    {
        // Test 08..., 628..., +628...
        $cases = [
            '081234567890' => '081234567890',
            '6281234567890' => '081234567890',
            '+6281234567890' => '081234567890',
            '+62 812-3456-7890' => '081234567890',
        ];

        foreach ($cases as $input => $expected) {
            $row = $this->validRow(['phone_number' => $input]);
            $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
                'organization_id' => $this->organization->id,
                'import_date' => '2026-06-01',
            ]);
            $this->assertTrue($result->valid, "Phone input '{$input}' should be valid.");
            $this->assertSame($expected, $result->rows[0]->normalizedData['phone_number']);
        }

        // Invalid phone numbers
        $invalid = ['0211234567', '123456', '+14155552671', '080123456789012345'];
        foreach ($invalid as $badPhone) {
            $row = $this->validRow(['phone_number' => $badPhone]);
            $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
                'organization_id' => $this->organization->id,
                'import_date' => '2026-06-01',
            ]);
            $this->assertFalse($result->valid, "Phone input '{$badPhone}' should be invalid.");
        }
    }

    public function test_identity_number_preserves_leading_zeros_and_rejects_non_16_digits(): void
    {
        // 16 digits starting with 0
        $nikWithLeadingZero = '0123456789012345';
        $row = $this->validRow(['identity_number' => $nikWithLeadingZero]);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result->valid);
        $this->assertSame($nikWithLeadingZero, $result->rows[0]->normalizedData['identity_number']);

        // 15 digits, 17 digits, non-numeric
        $invalidNiks = ['123456789012345', '12345678901234567', '317101230190000a'];
        foreach ($invalidNiks as $badNik) {
            $row = $this->validRow(['identity_number' => $badNik]);
            $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
                'organization_id' => $this->organization->id,
                'import_date' => '2026-06-01',
            ]);
            $this->assertFalse($result->valid);
            $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $result->rows[0]->errors[0]->code);
            // Verify safe message: raw NIK not disclosed
            $this->assertStringNotContainsString($badNik, $result->rows[0]->errors[0]->message);
        }
    }

    public function test_gender_and_company_code_validation(): void
    {
        // Invalid gender
        $rowBadGender = $this->validRow(['gender' => 'X']);
        $result1 = $this->validator->validateRows([$rowBadGender], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertFalse($result1->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $result1->rows[0]->errors[0]->code);

        // Company name instead of company_code
        $rowBadCompany = $this->validRow(['company_code' => 'PT Indonesia Power']);
        $result2 = $this->validator->validateRows([$rowBadCompany], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertFalse($result2->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $result2->rows[0]->errors[0]->code);
    }

    public function test_membership_type_defaults_to_ab_and_validates(): void
    {
        // Blank membership_type
        $rowBlank = $this->validRow(['membership_type' => '']);
        $result = $this->validator->validateRows([$rowBlank], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result->valid);
        $this->assertSame('AB', $result->rows[0]->normalizedData['membership_type']);

        // Invalid membership_type
        $rowInvalid = $this->validRow(['membership_type' => 'GOLD']);
        $resultInvalid = $this->validator->validateRows([$rowInvalid], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertFalse($resultInvalid->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $resultInvalid->rows[0]->errors[0]->code);
    }

    public function test_join_date_defaults_to_explicit_import_date_context(): void
    {
        // Blank join_date with explicit import_date in context
        $rowBlank = $this->validRow(['join_date' => '']);
        $result = $this->validator->validateRows([$rowBlank], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result->valid);
        $this->assertSame('2026-06-01', $result->rows[0]->normalizedData['join_date']);

        // Blank join_date with NO import_date in context
        $resultNoDate = $this->validator->validateRows([$rowBlank], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
        ]);
        $this->assertFalse($resultNoDate->valid);
        $this->assertSame(MemberImportValidator::CODE_MISSING_REQUIRED_FIELD, $resultNoDate->rows[0]->errors[0]->code);

        // Invalid calendar date
        $rowBadDate = $this->validRow(['join_date' => '2026-02-31']);
        $resultBad = $this->validator->validateRows([$rowBadDate], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertFalse($resultBad->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $resultBad->rows[0]->errors[0]->code);
    }

    public function test_notes_normalization_and_blank_handling(): void
    {
        $rowBlank = $this->validRow(['notes' => '   ']);
        $result = $this->validator->validateRows([$rowBlank], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result->valid);
        $this->assertNull($result->rows[0]->normalizedData['notes']);
    }

    #[DataProvider('supportedMemberCompanies')]
    public function test_supported_member_prefixes_and_company_codes_are_normalized(string $number, string $company): void
    {
        $result = $this->validator->validateRows([$this->validRow([
            'member_number' => '  '.strtolower($number).'  ',
            'company_code' => '  '.strtolower($company).'  ',
        ])], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->valid);
        $this->assertSame($number, $result->rows[0]->normalizedData['member_number']);
        $this->assertSame($company, $result->rows[0]->normalizedData['company_code']);
        $this->assertFalse($result->rows[0]->memberNumberGenerationRequired);
    }

    public static function supportedMemberCompanies(): array
    {
        return [
            ['KOP-001', 'IP'],
            ['KOP-002', 'CDB'],
            ['KOP-003', 'KOP'],
            ['KJY-001', 'IPS'],
            ['KJY-002', 'GS'],
            ['KOP-004', 'IPS'],
            ['KJY-003', 'IP'],
        ];
    }

    #[DataProvider('unsupportedMemberValues')]
    public function test_new_member_formats_keep_rejecting_invalid_values(string $field, string $value): void
    {
        $result = $this->validator->validateRows([$this->validRow([$field => $value])], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $this->assertNotEmpty(array_filter($result->rows[0]->errors, fn ($error) => $error->field === $field
            && $error->code === MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE));
    }

    public static function unsupportedMemberValues(): array
    {
        return [
            ['member_number', 'KJY-01'],
            ['member_number', 'KJY-ABC'],
            ['member_number', 'KJY001'],
            ['member_number', 'OTHER-001'],
            ['member_number', 'KJY-001X'],
            ['company_code', 'IPSS'],
            ['company_code', 'GPS'],
            ['company_code', 'Indonesia Power Services'],
        ];
    }

    public function test_kjy_numbers_are_deduplicated_after_normalization(): void
    {
        $result = $this->validator->validateRows([
            $this->validRow(['member_number' => 'KJY-001', 'company_code' => 'IPS']),
            $this->validRow([
                'member_number' => ' kjy-001 ', 'company_code' => 'GS',
                'email' => 'second-member@example.test', 'identity_number' => '3171012301900002',
            ]),
        ], MemberImportValidator::CANONICAL_HEADERS, ['organization_id' => $this->organization->id]);

        $this->assertFalse($result->valid);
        $this->assertNotEmpty(array_filter($result->rows[1]->errors, fn ($error) => $error->code === MemberImportValidator::CODE_DUPLICATE_MEMBER_NUMBER_BATCH));
    }

    public function test_member_number_blank_sets_generation_required(): void
    {
        $row = $this->validRow(['member_number' => '']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result->valid);
        $this->assertNull($result->rows[0]->normalizedData['member_number']);
        $this->assertTrue($result->rows[0]->memberNumberGenerationRequired);
    }

    public function test_batch_duplicate_detection_for_email_nik_and_member_no(): void
    {
        $row1 = $this->validRow([
            'member_number' => 'KOP-001',
            'email' => 'duplicate@example.com',
            'identity_number' => '3171012301900001',
        ]);

        $row2 = $this->validRow([
            'member_number' => 'KOP-001', // duplicate member_number
            'email' => 'duplicate@example.com', // duplicate email
            'identity_number' => '3171012301900001', // duplicate NIK
            'full_name' => 'Budi Pratama',
        ]);

        $result = $this->validator->validateRows([$row1, $row2], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $this->assertSame(2, $result->invalidRows);

        $row1Codes = array_map(fn ($e) => $e->code, $result->rows[0]->errors);
        $row2Codes = array_map(fn ($e) => $e->code, $result->rows[1]->errors);

        $this->assertContains(MemberImportValidator::CODE_DUPLICATE_EMAIL_BATCH, $row1Codes);
        $this->assertContains(MemberImportValidator::CODE_DUPLICATE_IDENTITY_NUMBER_BATCH, $row1Codes);
        $this->assertContains(MemberImportValidator::CODE_DUPLICATE_MEMBER_NUMBER_BATCH, $row1Codes);

        $this->assertContains(MemberImportValidator::CODE_DUPLICATE_EMAIL_BATCH, $row2Codes);
        $this->assertContains(MemberImportValidator::CODE_DUPLICATE_IDENTITY_NUMBER_BATCH, $row2Codes);
        $this->assertContains(MemberImportValidator::CODE_DUPLICATE_MEMBER_NUMBER_BATCH, $row2Codes);
    }

    public function test_database_conflict_detection_for_email_nik_and_member_no(): void
    {
        // Existing user email
        User::factory()->create([
            'email' => 'existing.user@example.com',
            'organization_id' => $this->organization->id,
        ]);

        // Existing cooperative member with NIK and member_no
        CooperativeMember::factory()->create([
            'organization_id' => $this->organization->id,
            'no_anggota' => 'KOP-999',
            'member_no' => 'KOP-999',
            'identity_number' => '3171012301909999',
            'email' => 'existing.member@example.com',
        ]);

        $rowConflict = $this->validRow([
            'member_number' => 'KOP-999',
            'email' => 'existing.user@example.com',
            'identity_number' => '3171012301909999',
        ]);

        $result = $this->validator->validateRows([$rowConflict], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $codes = array_map(fn ($e) => $e->code, $result->rows[0]->errors);

        $this->assertContains(MemberImportValidator::CODE_EMAIL_ALREADY_EXISTS, $codes);
        $this->assertContains(MemberImportValidator::CODE_IDENTITY_NUMBER_ALREADY_EXISTS, $codes);
        $this->assertContains(MemberImportValidator::CODE_MEMBER_NUMBER_ALREADY_EXISTS, $codes);

        // Verify safe error messages (no raw NIK exposed)
        foreach ($result->rows[0]->errors as $err) {
            if ($err->code === MemberImportValidator::CODE_IDENTITY_NUMBER_ALREADY_EXISTS) {
                $this->assertStringNotContainsString('3171012301909999', $err->message);
            }
        }
    }

    public function test_employee_reference_blank_resolves_not_provided(): void
    {
        $row = $this->validRow(['employee_number' => '']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->valid);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_NOT_PROVIDED, $result->rows[0]->employeeResolutionStatus);
        $this->assertNull($result->rows[0]->resolvedEmployeeId);
        $this->assertFalse($result->rows[0]->manualReviewRequired);
        $this->assertTrue($result->rows[0]->persistable);
    }

    public function test_employee_reference_resolves_in_authoritative_organization(): void
    {
        $employee = Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'IP-102938',
        ]);

        $row = $this->validRow(['employee_number' => 'IP-102938']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->valid);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_RESOLVED, $result->rows[0]->employeeResolutionStatus);
        $this->assertSame($employee->id, $result->rows[0]->resolvedEmployeeId);
        $this->assertFalse($result->rows[0]->manualReviewRequired);
        $this->assertTrue($result->rows[0]->persistable);
    }

    public function test_employee_reference_fails_closed_when_organization_context_missing(): void
    {
        $row = $this->validRow(['employee_number' => 'IP-102938']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'import_date' => '2026-06-01',
            // No organization_id provided!
        ]);

        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_UNRESOLVED, $result->rows[0]->employeeResolutionStatus);
        $this->assertTrue($result->rows[0]->manualReviewRequired);
        $this->assertFalse($result->rows[0]->persistable);
        $this->assertSame(MemberImportValidator::CODE_REFERENCE_CONTEXT_UNRESOLVED, $result->rows[0]->errors[0]->code);
    }

    public function test_employee_reference_unresolved_when_not_found_or_org_mismatched(): void
    {
        $otherOrg = Organization::factory()->create(['code' => 'ORG-OTHER']);
        Employee::factory()->create([
            'organization_id' => $otherOrg->id,
            'employee_code' => 'IP-999999',
        ]);

        // Querying with $this->organization->id, but employee belongs to $otherOrg
        $row = $this->validRow(['employee_number' => 'IP-999999']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_UNRESOLVED, $result->rows[0]->employeeResolutionStatus);
        $this->assertTrue($result->rows[0]->manualReviewRequired);
        $this->assertFalse($result->rows[0]->persistable);
        $this->assertSame(MemberImportValidator::CODE_UNRESOLVED_EMPLOYEE_REFERENCE, $result->rows[0]->errors[0]->code);

        // Unresolved employee reference is NEVER saved to notes!
        $this->assertSame('Catatan anggota aktif', $result->rows[0]->normalizedData['notes']);
    }

    public function test_employee_reference_fails_when_already_linked_to_active_member(): void
    {
        $employee = Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'IP-888888',
        ]);

        CooperativeMember::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_id' => $employee->id,
        ]);

        $row = $this->validRow(['employee_number' => 'IP-888888']);
        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_CONFLICT, $result->rows[0]->employeeResolutionStatus);
        $this->assertTrue($result->rows[0]->manualReviewRequired);
        $this->assertFalse($result->rows[0]->persistable);
        $this->assertSame(MemberImportValidator::CODE_EMPLOYEE_REFERENCE_CONFLICT, $result->rows[0]->errors[0]->code);
    }

    public function test_employee_reference_fails_when_batch_duplicates_resolve_to_same_employee(): void
    {
        $employee = Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'IP-777777',
        ]);

        $row1 = $this->validRow([
            'member_number' => 'KOP-101',
            'email' => 'emp1@example.com',
            'identity_number' => '3171012301900101',
            'employee_number' => 'IP-777777',
        ]);

        $row2 = $this->validRow([
            'member_number' => 'KOP-102',
            'email' => 'emp2@example.com',
            'identity_number' => '3171012301900102',
            'employee_number' => 'IP-777777',
        ]);

        $result = $this->validator->validateRows([$row1, $row2], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_CONFLICT, $result->rows[0]->employeeResolutionStatus);
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_CONFLICT, $result->rows[1]->employeeResolutionStatus);
        $this->assertSame(MemberImportValidator::CODE_EMPLOYEE_REFERENCE_CONFLICT, $result->rows[0]->errors[0]->code);
    }

    public function test_no_persistence_guarantee(): void
    {
        $membersBefore = CooperativeMember::withTrashed()->count();
        $usersBefore = User::count();
        $employeesBefore = Employee::count();
        $auditBefore = AuditLog::count();
        $socialBefore = SocialAccount::count();

        $rows = [
            $this->validRow(),
            $this->validRow([
                'member_number' => 'KOP-002',
                'email' => 'user2@example.com',
                'identity_number' => '3171012301900002',
            ]),
        ];

        $this->validator->validateRows($rows, MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertSame($membersBefore, CooperativeMember::withTrashed()->count(), 'CooperativeMember count must be unchanged.');
        $this->assertSame($usersBefore, User::count(), 'User count must be unchanged.');
        $this->assertSame($employeesBefore, Employee::count(), 'Employee count must be unchanged.');
        $this->assertSame($auditBefore, AuditLog::count(), 'AuditLog count must be unchanged.');
        $this->assertSame($socialBefore, SocialAccount::count(), 'SocialAccount count must be unchanged.');
    }

    public function test_canonical_import_template_file_validation(): void
    {
        $templatePath = base_path('docs/onboarding/member-import-template.csv');
        $this->assertFileExists($templatePath);

        // Create the 3 employees referenced in the template for $this->organization
        Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'IP-102938',
        ]);
        Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'CDB-204911',
        ]);
        Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'IP-305819',
        ]);

        CooperativeContributionType::factory()->create([
            'category' => 'POKOK',
            'is_active' => true,
        ]);
        CooperativeContributionType::factory()->create([
            'category' => 'WAJIB',
            'is_active' => true,
        ]);
        CooperativeContributionType::factory()->create([
            'category' => 'SUKARELA',
            'is_active' => true,
        ]);
        CooperativeContributionType::factory()->create([
            'category' => 'KHUSUS',
            'is_active' => true,
        ]);

        $result = $this->validator->validateFile($templatePath, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
            'opening_balance_cutoff_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->headerValid);
        $this->assertTrue($result->valid);
        $this->assertSame(6, $result->totalRows);
        $this->assertSame(6, $result->validRows);
        $this->assertSame(0, $result->invalidRows);
        $this->assertSame('KJY-001', $result->rows[4]->normalizedData['member_number']);
        $this->assertSame('IPS', $result->rows[4]->normalizedData['company_code']);
        $this->assertSame('KJY-002', $result->rows[5]->normalizedData['member_number']);
        $this->assertSame('GS', $result->rows[5]->normalizedData['company_code']);

        // Row 1 (KOP-001): resolved employee IP-102938
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_RESOLVED, $result->rows[0]->employeeResolutionStatus);
        $this->assertFalse($result->rows[0]->memberNumberGenerationRequired);

        // Row 3 (KOP-003): ALB non-karyawan with blank employee_number
        $this->assertSame(MemberImportValidator::EMPLOYEE_RESOLUTION_NOT_PROVIDED, $result->rows[2]->employeeResolutionStatus);
        $this->assertSame('ALB', $result->rows[2]->normalizedData['membership_type']);

        // Row 4 (blank member_number): auto-generate required
        $this->assertNull($result->rows[3]->normalizedData['member_number']);
        $this->assertTrue($result->rows[3]->memberNumberGenerationRequired);
    }

    public function test_full_name_normalization_is_trim_only_preserving_internal_whitespace_and_text(): void
    {
        $nameWithInternalSpaces = 'Ir.   H.   Budi   Santoso,   M.Sc.';
        $row = $this->validRow([
            'full_name' => '   '.$nameWithInternalSpaces.'   ',
        ]);

        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->valid);
        $this->assertSame($nameWithInternalSpaces, $result->rows[0]->normalizedData['full_name']);
    }

    public function test_full_name_boundary_validation_99_and_100_pass_101_fails(): void
    {
        // 1. 99 characters passes (trim-only, preserving internal whitespace)
        // 'Ir.   ' (6) + 87 'A's + '   Jr.' (6) = 99 characters
        $name99 = 'Ir.   '.str_repeat('A', 87).'   Jr.';
        $this->assertSame(99, mb_strlen($name99));

        $row99 = $this->validRow([
            'full_name' => '   '.$name99.'   ',
        ]);
        $result99 = $this->validator->validateRows([$row99], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result99->valid);
        $this->assertSame($name99, $result99->rows[0]->normalizedData['full_name']);
        $this->assertSame(99, mb_strlen($result99->rows[0]->normalizedData['full_name']));

        // 2. 100 characters passes (authoritative maximum persistence boundary)
        // 'Ir.   ' (6) + 88 'A's + '   Jr.' (6) = 100 characters
        $name100 = 'Ir.   '.str_repeat('A', 88).'   Jr.';
        $this->assertSame(100, mb_strlen($name100));

        $row100 = $this->validRow([
            'full_name' => '   '.$name100.'   ',
        ]);
        $result100 = $this->validator->validateRows([$row100], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($result100->valid);
        $this->assertSame($name100, $result100->rows[0]->normalizedData['full_name']);
        $this->assertSame(100, mb_strlen($result100->rows[0]->normalizedData['full_name']));

        // 3. 101 characters fails closed (no truncation, no silent shortening)
        $name101 = str_repeat('A', 101);
        $this->assertSame(101, mb_strlen($name101));

        $row101 = $this->validRow([
            'full_name' => $name101,
        ]);
        $result101 = $this->validator->validateRows([$row101], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertFalse($result101->valid);
        $errors101 = $result101->rows[0]->errors;
        $this->assertCount(1, $errors101);
        $this->assertSame('full_name', $errors101[0]->field);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $errors101[0]->code);
        $this->assertSame('Nama lengkap maksimal 100 karakter.', $errors101[0]->message);
    }

    public function test_full_name_rejects_fewer_than_3_characters(): void
    {
        $row = $this->validRow([
            'full_name' => '  AB  ',
        ]);

        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertFalse($result->valid);
        $errors = $result->rows[0]->errors;
        $this->assertCount(1, $errors);
        $this->assertSame('full_name', $errors[0]->field);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $errors[0]->code);
        $this->assertSame('Nama lengkap minimal 3 karakter.', $errors[0]->message);
    }

    public function test_address_boundary_validation_max_1000(): void
    {
        // 1000 characters is accepted
        $address1000 = str_repeat('A', 1000);
        $rowValid = $this->validRow(['address' => '   '.$address1000.'   ']);
        $resultValid = $this->validator->validateRows([$rowValid], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertTrue($resultValid->valid);
        $this->assertSame($address1000, $resultValid->rows[0]->normalizedData['address']);

        // 1001 characters is rejected
        $address1001 = str_repeat('A', 1001);
        $rowInvalid = $this->validRow(['address' => $address1001]);
        $resultInvalid = $this->validator->validateRows([$rowInvalid], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);
        $this->assertFalse($resultInvalid->valid);
        $this->assertSame(MemberImportValidator::CODE_INVALID_CONTROLLED_VALUE, $resultInvalid->rows[0]->errors[0]->code);
        $this->assertSame('Alamat domisili maksimal 1000 karakter.', $resultInvalid->rows[0]->errors[0]->message);
    }

    public function test_import_row_result_does_not_expose_raw_nik_in_raw_data_or_to_array_or_json(): void
    {
        $rawNik = '3171012301900001';
        $row = $this->validRow([
            'identity_number' => $rawNik,
        ]);

        $result = $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $this->assertTrue($result->valid);
        $rowResult = $result->rows[0];

        // 1. Internal normalizedData contains the normalized raw NIK for ONB-06 persistence
        $this->assertSame($rawNik, $rowResult->normalizedData['identity_number']);

        // 2. rawData property on ImportRowResult has identity_number redacted
        $this->assertArrayHasKey('identity_number', $rowResult->rawData);
        $this->assertSame('[REDACTED]', $rowResult->rawData['identity_number']);
        $this->assertNotSame($rawNik, $rowResult->rawData['identity_number']);

        // 3. toArray()['raw_data']['identity_number'] does NOT contain raw NIK
        $rowArray = $rowResult->toArray();
        $this->assertSame('[REDACTED]', $rowArray['raw_data']['identity_number']);
        $this->assertNotSame($rawNik, $rowArray['raw_data']['identity_number']);

        // 4. toArray()['normalized_data']['identity_number'] does NOT contain raw NIK
        $this->assertSame('[REDACTED]', $rowArray['normalized_data']['identity_number']);
        $this->assertNotSame($rawNik, $rowArray['normalized_data']['identity_number']);

        // 5. Internal normalizedData is NOT mutated by toArray()
        $this->assertSame($rawNik, $rowResult->normalizedData['identity_number']);

        // 6. json_encode(ImportRowResult) does NOT contain raw NIK
        $rowJson = json_encode($rowResult);
        $this->assertIsString($rowJson);
        $this->assertStringNotContainsString($rawNik, $rowJson);
        $decodedRow = json_decode($rowJson, true);
        $this->assertSame('[REDACTED]', $decodedRow['raw_data']['identity_number']);
        $this->assertSame('[REDACTED]', $decodedRow['normalized_data']['identity_number']);

        // 7. json_encode(ImportValidationResult) does NOT contain raw NIK
        $batchJson = json_encode($result);
        $this->assertIsString($batchJson);
        $this->assertStringNotContainsString($rawNik, $batchJson);
        $decodedBatch = json_decode($batchJson, true);
        $this->assertSame('[REDACTED]', $decodedBatch['rows'][0]['raw_data']['identity_number']);
        $this->assertSame('[REDACTED]', $decodedBatch['rows'][0]['normalized_data']['identity_number']);

        // 8. Serialized output still contains all required non-sensitive ONB-05 fields
        $this->assertSame('KOP-001', $decodedBatch['rows'][0]['normalized_data']['member_number']);
        $this->assertSame('Ahmad Pratama', $decodedBatch['rows'][0]['normalized_data']['full_name']);
        $this->assertSame('ahmad.pratama.dummy@example.com', $decodedBatch['rows'][0]['normalized_data']['email']);
        $this->assertSame('081234560001', $decodedBatch['rows'][0]['normalized_data']['phone_number']);
        $this->assertSame('L', $decodedBatch['rows'][0]['normalized_data']['gender']);
        $this->assertSame('IP', $decodedBatch['rows'][0]['normalized_data']['company_code']);
        $this->assertNull($decodedBatch['rows'][0]['normalized_data']['employee_number']);
        $this->assertSame('Jl. Merdeka No. 10, Jakarta Pusat', $decodedBatch['rows'][0]['normalized_data']['address']);
        $this->assertSame('AB', $decodedBatch['rows'][0]['normalized_data']['membership_type']);
        $this->assertSame('2026-06-01', $decodedBatch['rows'][0]['normalized_data']['join_date']);
        $this->assertSame('Catatan anggota aktif', $decodedBatch['rows'][0]['normalized_data']['notes']);

        // 9. Test direct instantiation of ImportRowResult to prove immutability and privacy contract
        $directRowResult = new ImportRowResult(
            rowNumber: 1,
            valid: true,
            rawData: ['identity_number' => $rawNik, 'full_name' => 'Direct Test'],
            normalizedData: ['identity_number' => $rawNik, 'full_name' => 'Direct Test'],
            resolvedEmployeeId: null,
            employeeResolutionStatus: MemberImportValidator::EMPLOYEE_RESOLUTION_NOT_PROVIDED,
            memberNumberGenerationRequired: false,
            manualReviewRequired: false,
            persistable: true,
        );
        $this->assertSame($rawNik, $directRowResult->normalizedData['identity_number']);
        $this->assertSame('[REDACTED]', $directRowResult->rawData['identity_number']);
        $this->assertSame('[REDACTED]', $directRowResult->toArray()['raw_data']['identity_number']);
        $this->assertSame('[REDACTED]', $directRowResult->toArray()['normalized_data']['identity_number']);
        $this->assertStringNotContainsString($rawNik, (string) json_encode($directRowResult));
        $this->assertSame($rawNik, $directRowResult->normalizedData['identity_number']);
    }

    public function test_employee_resolution_query_is_scoped_to_organization_at_sql_level(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = [
                'sql' => $query->sql,
                'bindings' => $query->bindings,
            ];
        });

        Employee::factory()->create([
            'organization_id' => $this->organization->id,
            'employee_code' => 'IP-112233',
        ]);

        $row = $this->validRow(['employee_number' => 'IP-112233']);
        $this->validator->validateRows([$row], MemberImportValidator::CANONICAL_HEADERS, [
            'organization_id' => $this->organization->id,
            'import_date' => '2026-06-01',
        ]);

        $employeeQueries = array_filter($queries, function ($q) {
            return str_contains(strtolower($q['sql']), 'from "employees"')
                || str_contains(strtolower($q['sql']), 'from `employees`')
                || str_contains(strtolower($q['sql']), 'employees');
        });

        $this->assertNotEmpty($employeeQueries, 'Expected query against employees table.');
        foreach ($employeeQueries as $q) {
            $sql = strtolower($q['sql']);
            if (str_contains($sql, 'select') && str_contains($sql, 'employee_code')) {
                $this->assertStringContainsString('organization_id', $sql, 'Employee query must contain organization_id in WHERE clause.');
                $this->assertContains((string) $this->organization->id, array_map('strval', $q['bindings']), 'Bindings must include the explicit organization ID.');
            }
        }
    }
}
