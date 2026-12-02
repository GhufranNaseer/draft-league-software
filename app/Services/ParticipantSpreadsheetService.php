<?php

namespace App\Services;

use App\Models\Category;
use App\Models\League;
use App\Models\Participant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

class ParticipantSpreadsheetService
{
    public const DEFAULT_PROFILE_PUBLIC_RELATIVE = Participant::DEFAULT_PROFILE_PUBLIC_RELATIVE;

    public const DEFAULT_PROFILE_STORAGE_PATH = Participant::DEFAULT_PROFILE_STORAGE_PATH;

    /**
     * Parse an uploaded .xlsx or .csv file into normalized associative row arrays.
     *
     * @return array<int, array<string, string>>
     */
    public function parseFile(string $filePath, string $extension): array
    {
        $ext = strtolower(trim($extension));

        $rawRows = match ($ext) {
            'xlsx' => $this->readXlsxRows($filePath),
            'csv', 'txt' => $this->readCsvRows($filePath),
            default => throw new RuntimeException('Unsupported file format. Please upload an .xlsx or .csv file.'),
        };

        if (count($rawRows) < 2) {
            return [];
        }

        $headerRow = array_shift($rawRows);
        $headers = array_map(fn ($value) => $this->normalizeHeader((string) $value), $headerRow);

        $normalizedRows = [];
        foreach ($rawRows as $row) {
            $assoc = [];
            $hasAnyValue = false;

            foreach ($headers as $colIndex => $headerKey) {
                if ($headerKey === '') {
                    continue;
                }

                $cellValue = trim((string) ($row[$colIndex] ?? ''));
                if ($cellValue !== '') {
                    $hasAnyValue = true;
                }

                $assoc[$headerKey] = $cellValue;
            }

            if ($hasAnyValue) {
                $normalizedRows[] = $assoc;
            }
        }

        return $normalizedRows;
    }

    /**
     * Import parsed spreadsheet rows as pending participants with the default profile image.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array{imported: int, skipped_duplicates: int, skipped_empty: int}
     */
    public function importRows(array $rows, string $defaultLeagueType): array
    {
        $this->ensureDefaultProfileOnPublicDisk();

        $activeLeagues = League::query()->where('is_active', true)->get();
        $categoriesByLowerName = Category::query()
            ->get(['id', 'name'])
            ->keyBy(fn (Category $category) => Str::lower(trim($category->name)));

        $existingEmails = Participant::query()
            ->pluck('email')
            ->map(fn ($email) => Str::lower(trim((string) $email)))
            ->filter()
            ->flip()
            ->all();

        $imported = 0;
        $skippedDuplicates = 0;
        $skippedEmpty = 0;

        DB::transaction(function () use (
            $rows,
            $defaultLeagueType,
            $activeLeagues,
            $categoriesByLowerName,
            &$existingEmails,
            &$imported,
            &$skippedDuplicates,
            &$skippedEmpty
        ): void {
            foreach ($rows as $row) {
                [$firstName, $lastName] = $this->resolveNames($row);

                if ($firstName === '') {
                    $skippedEmpty++;

                    continue;
                }

                $nickName = $this->firstNonEmpty($row, ['nick_name', 'nickname', 'nick_name_alias', 'alias']) ?: $firstName;

                $rawEmail = Str::lower($this->firstNonEmpty($row, ['email', 'email_address', 'e_mail']));
                if ($rawEmail !== '' && isset($existingEmails[$rawEmail])) {
                    $skippedDuplicates++;

                    continue;
                }

                $email = $rawEmail !== ''
                    ? $rawEmail
                    : Str::slug($firstName.'-'.$lastName, '.').'.'.Str::lower(Str::random(6)).'@imported.local';

                while (isset($existingEmails[$email])) {
                    $email = Str::slug($firstName.'-'.$lastName, '.').'.'.Str::lower(Str::random(6)).'@imported.local';
                }

                $existingEmails[$email] = true;

                $skills = $this->resolveSkills($row);
                $mobile = $this->firstNonEmpty($row, ['mobile', 'phone', 'phone_number', 'contact', 'contact_number']);
                $emergencyContact = $this->firstNonEmpty($row, ['emergency_contact', 'emergency', 'emergency_number']) ?: $mobile;
                $city = $this->firstNonEmpty($row, ['city']);
                $address = $this->firstNonEmpty($row, ['address', 'home_address']);
                $dob = $this->resolveDob($this->firstNonEmpty($row, ['dob', 'date_of_birth', 'birth_date']));
                $nationality = $this->firstNonEmpty($row, ['nationality']) ?: 'Pakistan';
                $kitSize = $this->resolveKitSize($this->firstNonEmpty($row, ['kit_size', 'size', 't_shirt_size']));
                $shirtNumber = $this->firstNonEmpty($row, ['shirt_number', 'jersey_number', 'number']) ?: '0';
                $leagueType = $this->resolveLeagueType($this->firstNonEmpty($row, ['league_type', 'league']), $activeLeagues, $defaultLeagueType);
                $performance = $this->resolvePerformance($row);

                $draftCategoryName = Str::lower($this->firstNonEmpty($row, ['draft_category', 'assigned_category']));
                $draftCategoryId = $draftCategoryName !== '' ? ($categoriesByLowerName->get($draftCategoryName)?->id) : null;

                Participant::create([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'nick_name' => $nickName,
                    'passport_picture' => self::DEFAULT_PROFILE_STORAGE_PATH,
                    'id_picture' => '',
                    'skill_categories' => $skills,
                    'performance' => $performance,
                    'city' => $city,
                    'address' => $address,
                    'mobile' => $mobile,
                    'emergency_contact' => $emergencyContact,
                    'email' => $email,
                    'dob' => $dob,
                    'nationality' => $nationality,
                    'league_type' => $leagueType,
                    'identity' => '',
                    'kit_size' => $kitSize,
                    'shirt_number' => $shirtNumber,
                    'status' => 'pending',
                    'category_id' => $draftCategoryId,
                ]);

                $imported++;
            }
        });

        return [
            'imported' => $imported,
            'skipped_duplicates' => $skippedDuplicates,
            'skipped_empty' => $skippedEmpty,
        ];
    }

    /**
     * Build a sample .xlsx template file and return the temporary file path.
     */
    public function createSampleXlsx(): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'ptpl_import_');
        if ($tempPath === false) {
            throw new RuntimeException('Unable to create temporary file for sample Excel template.');
        }

        $xlsxPath = $tempPath.'.xlsx';
        @unlink($tempPath);

        $headers = [
            'First Name',
            'Last Name',
            'Nick Name',
            'Player Category',
            'Player Style',
            'Previous Edition',
            'Performance',
            'Mobile',
            'Emergency Contact',
            'Email',
            'City',
            'Address',
            'DOB',
            'Kit Size',
            'Shirt Number',
            'League',
        ];

        $sampleRow = [
            'Ali',
            'Raza',
            'AliR',
            'Batsman',
            'Right-Handed Batsman',
            'KTPL Season 4',
            'Top scorer in Karachi tape-ball league',
            '+92 300 1234567',
            '+92 300 7654321',
            'aliraza.sample@example.com',
            'Karachi',
            'Gulshan-e-Iqbal Block 13',
            '1998-05-14',
            'large',
            '18',
            'male',
        ];

        $rowsXml = $this->buildXlsxRowXml(1, $headers).$this->buildXlsxRowXml(2, $sampleRow);

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .'</worksheet>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';

        $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Players" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to build sample Excel file.');
        }

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $rootRelsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $xlsxPath;
    }

    /**
     * Ensure the default profile image is copied into public storage disk.
     */
    public function ensureDefaultProfileOnPublicDisk(): void
    {
        if (Storage::disk('public')->exists(self::DEFAULT_PROFILE_STORAGE_PATH)) {
            return;
        }

        $sourcePath = public_path(self::DEFAULT_PROFILE_PUBLIC_RELATIVE);
        if (is_file($sourcePath)) {
            $contents = file_get_contents($sourcePath);
            if ($contents !== false) {
                Storage::disk('public')->put(self::DEFAULT_PROFILE_STORAGE_PATH, $contents);
            }
        }
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open uploaded CSV file.');
        }

        $rows = [];
        $lineIndex = 0;

        while (($data = fgetcsv($handle)) !== false) {
            if ($lineIndex === 0 && isset($data[0])) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]);
            }
            $rows[] = array_map(fn ($value) => trim((string) $value), $data);
            $lineIndex++;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readXlsxRows(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Unable to open uploaded Excel (.xlsx) file.');
        }

        $sharedStrings = $this->extractSharedStrings($zip);
        $sheetPath = $this->resolveFirstWorksheetPath($zip);
        $sheetXmlString = $zip->getFromName($sheetPath);
        $zip->close();

        if ($sheetXmlString === false) {
            throw new RuntimeException('Worksheet not found inside Excel (.xlsx) file.');
        }

        $xml = @simplexml_load_string($sheetXmlString);
        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Invalid worksheet XML inside Excel (.xlsx) file.');
        }

        $rows = [];
        $sheetData = $xml->sheetData ?? null;
        if (! $sheetData) {
            return [];
        }

        foreach ($sheetData->row as $rowElement) {
            $rowValues = [];
            $maxCol = -1;

            foreach ($rowElement->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIndex = $ref !== '' ? $this->columnLettersToIndex($ref) : ($maxCol + 1);
                $maxCol = max($maxCol, $colIndex);

                $type = (string) ($cell['t'] ?? '');
                $value = '';

                if ($type === 's') {
                    $idx = (int) ((string) ($cell->v ?? 0));
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = $this->extractInlineString($cell);
                } elseif ($type === 'b') {
                    $value = ((string) ($cell->v ?? '0')) === '1' ? '1' : '0';
                } else {
                    $value = (string) ($cell->v ?? '');
                }

                $rowValues[$colIndex] = trim($value);
            }

            if ($maxCol >= 0) {
                $filled = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $filled[$i] = $rowValues[$i] ?? '';
                }
                $rows[] = $filled;
            }
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function extractSharedStrings(ZipArchive $zip): array
    {
        $xmlString = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlString === false) {
            return [];
        }

        $xml = @simplexml_load_string($xmlString);
        if (! $xml instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $combined = '';
                foreach ($si->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                $strings[] = $combined;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $wb = @simplexml_load_string($workbookXml);
            $rels = @simplexml_load_string($relsXml);

            if ($wb instanceof SimpleXMLElement && $rels instanceof SimpleXMLElement) {
                $firstSheet = $wb->sheets->sheet[0] ?? null;
                if ($firstSheet) {
                    $rAttrs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $relId = (string) ($rAttrs['id'] ?? '');

                    foreach ($rels->Relationship as $rel) {
                        if ((string) ($rel['Id'] ?? '') === $relId) {
                            $target = ltrim((string) ($rel['Target'] ?? ''), '/');
                            if (! Str::startsWith($target, 'xl/')) {
                                $target = 'xl/'.$target;
                            }
                            if ($zip->locateName($target) !== false) {
                                return $target;
                            }
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function extractInlineString(SimpleXMLElement $cell): string
    {
        if (isset($cell->is->t)) {
            return (string) $cell->is->t;
        }

        if (isset($cell->is->r)) {
            $combined = '';
            foreach ($cell->is->r as $run) {
                $combined .= (string) ($run->t ?? '');
            }

            return $combined;
        }

        return '';
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Za-z]+)/', $cellRef, $matches)) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $len = strlen($letters);

        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    /**
     * @param  array<int, string>  $values
     */
    private function buildXlsxRowXml(int $rowNumber, array $values): string
    {
        $cellsXml = '';
        foreach ($values as $colIdx => $value) {
            $colRef = $this->indexToColumnLetters($colIdx).$rowNumber;
            $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $cellsXml .= '<c r="'.$colRef.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
        }

        return '<row r="'.$rowNumber.'">'.$cellsXml.'</row>';
    }

    private function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;

        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    private function normalizeHeader(string $header): string
    {
        return Str::of($header)
            ->trim()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->value();
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<int, string>  $keys
     */
    private function firstNonEmpty(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            $val = trim((string) ($row[$key] ?? ''));
            if ($val !== '') {
                return $val;
            }
        }

        return '';
    }

    /**
     * @param  array<string, string>  $row
     * @return array{0: string, 1: string}
     */
    private function resolveNames(array $row): array
    {
        $first = $this->firstNonEmpty($row, ['first_name', 'firstname']);
        $last = $this->firstNonEmpty($row, ['last_name', 'lastname', 'surname']);

        if ($first !== '') {
            return [$first, $last !== '' ? $last : '-'];
        }

        $full = $this->firstNonEmpty($row, ['name', 'full_name', 'player_name']);
        if ($full === '') {
            return ['', ''];
        }

        $parts = preg_split('/\s+/', $full, 2) ?: [];

        return [
            trim((string) ($parts[0] ?? '')),
            trim((string) ($parts[1] ?? '-')) ?: '-',
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return array<int, string>
     */
    private function resolveSkills(array $row): array
    {
        $skills = [];

        $playerCategory = $this->firstNonEmpty($row, ['player_category', 'category', 'role', 'main_skill']);
        $playerStyle = $this->firstNonEmpty($row, ['player_style', 'style', 'playing_style']);

        if ($playerCategory !== '') {
            $skills[] = $playerCategory;
        }
        if ($playerStyle !== '') {
            $skills[] = $playerStyle;
        }

        if (! empty($skills)) {
            return array_values(array_unique($skills));
        }

        $combined = $this->firstNonEmpty($row, ['skills', 'skill_categories', 'skill', 'skill_category']);
        if ($combined === '') {
            return [];
        }

        return collect(preg_split('/[\/,|]+/', $combined) ?: [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>  $row
     */
    private function resolvePerformance(array $row): ?string
    {
        $edition = $this->firstNonEmpty($row, ['previous_edition', 'edition']);
        $details = $this->firstNonEmpty($row, ['performance', 'performance_details', 'achievements']);

        if ($edition !== '' && $details !== '') {
            return $edition.' - '.$details;
        }

        if ($edition !== '') {
            return $edition;
        }

        return $details !== '' ? $details : null;
    }

    private function resolveDob(string $rawDob): string
    {
        if ($rawDob === '') {
            return '2000-01-01';
        }

        if (is_numeric($rawDob) && (float) $rawDob > 1000 && (float) $rawDob < 90000) {
            $unixTimestamp = (int) round(((float) $rawDob - 25569) * 86400);

            return gmdate('Y-m-d', $unixTimestamp);
        }

        try {
            return Carbon::parse($rawDob)->format('Y-m-d');
        } catch (Throwable) {
            return '2000-01-01';
        }
    }

    private function resolveKitSize(string $rawSize): string
    {
        $normalized = Str::lower(trim($rawSize));

        return match ($normalized) {
            's', 'small' => 'small',
            'm', 'med', 'medium' => 'medium',
            'l', 'large' => 'large',
            'xl', 'extra large' => 'xl',
            'xxl', '2xl' => 'xxl',
            default => 'medium',
        };
    }

    private function resolveLeagueType(string $rawLeague, $activeLeagues, string $fallback): string
    {
        $needle = Str::lower(trim($rawLeague));
        if ($needle !== '') {
            foreach ($activeLeagues as $league) {
                if (Str::lower($league->slug) === $needle || Str::lower($league->name) === $needle) {
                    return (string) $league->slug;
                }
            }
        }

        return $fallback;
    }
}
