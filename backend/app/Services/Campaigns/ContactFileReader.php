<?php

namespace App\Services\Campaigns;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ContactFileReader
{
    /** @return list<array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>}> */
    public function read(UploadedFile $file): array
    {
        $rows = strtolower($file->getClientOriginalExtension()) === 'xlsx'
            ? $this->readXlsx($file->getRealPath())
            : $this->readCsv($file->getRealPath());

        if (count($rows) > config('campaigns.max_contacts')) {
            throw ValidationException::withMessages(['file' => 'The upload exceeds the 20,000 contact limit.']);
        }

        return $rows;
    }

    /** @return list<array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>}> */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded CSV could not be read.']);
        }

        $headers = fgetcsv($handle);
        if (! is_array($headers)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'The file must contain a header row and contact data.']);
        }

        $headers = array_map(fn ($header) => strtolower(trim(ltrim((string) $header, "\xEF\xBB\xBF"))), $headers);
        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            $rows[] = $this->rowFromValues($headers, $values);
        }
        fclose($handle);

        return $this->validatePhoneHeader($headers, $rows);
    }

    /** @return list<array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>}> */
    private function readXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => 'XLSX upload requires the PHP zip extension.']);
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'The Excel workbook could not be opened.']);
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false && ($shared = simplexml_load_string($sharedXml))) {
            foreach ($shared->xpath('//*[local-name()="si"]') ?: [] as $item) {
                $parts = [];
                foreach ($item->xpath('.//*[local-name()="t"]') ?: [] as $part) {
                    $parts[] = (string) $part;
                }
                $sharedStrings[] = implode('', $parts);
            }
        }

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false || ! ($xml = simplexml_load_string($sheet))) {
            throw ValidationException::withMessages(['file' => 'The Excel workbook has no readable first sheet.']);
        }

        $matrix = [];
        foreach ($xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $row) {
            $values = [];
            foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                preg_match('/^[A-Z]+/', (string) $cell['r'], $match);
                $column = $this->columnIndex($match[0] ?? 'A');
                $type = (string) $cell['t'];
                $valueNode = $cell->xpath('./*[local-name()="v"]')[0] ?? null;
                $value = $valueNode ? (string) $valueNode : '';
                if ($type === 's') {
                    $value = $sharedStrings[(int) $value] ?? '';
                } elseif ($type === 'inlineStr') {
                    $textNode = $cell->xpath('.//*[local-name()="t"]')[0] ?? null;
                    $value = $textNode ? (string) $textNode : '';
                }
                $values[$column] = $value;
            }
            if ($values) {
                $lastColumn = max(array_keys($values));
                $contiguous = [];
                for ($column = 0; $column <= $lastColumn; $column++) {
                    $contiguous[] = $values[$column] ?? '';
                }
                $matrix[] = $contiguous;
            }
        }

        $headers = array_map(fn ($header) => strtolower(trim((string) $header)), array_shift($matrix) ?? []);
        $rows = array_map(fn ($values) => $this->rowFromValues($headers, $values), $matrix);

        return $this->validatePhoneHeader($headers, $rows);
    }

    /** @param list<string> $headers @param list<string> $values @return array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>} */
    private function rowFromValues(array $headers, array $values): array
    {
        $width = max(count($headers), count($values));
        $record = array_combine(array_pad($headers, $width, ''), array_pad($values, $width, '')) ?: [];
        $phone = trim((string) ($record['phone_e164'] ?? $record['phone'] ?? $record['number'] ?? ''));
        $name = trim((string) ($record['name'] ?? ''));
        $context = trim((string) ($record['context'] ?? ''));
        $reserved = ['name', 'context', 'phone_e164', 'phone', 'number'];
        $customFields = [];
        foreach ($record as $key => $value) {
            if ($key !== '' && ! in_array($key, $reserved, true) && trim((string) $value) !== '') {
                $customFields[$key] = trim((string) $value);
            }
        }

        return [
            'name' => $name === '' ? null : $name,
            'phone' => $phone,
            'context' => $context === '' ? null : $context,
            'custom_fields' => $customFields,
        ];
    }

    /** @param list<string> $headers @param list<array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>}> $rows @return list<array{name: ?string, phone: string, context: ?string, custom_fields: array<string, string>}> */
    private function validatePhoneHeader(array $headers, array $rows): array
    {
        if (! array_intersect(['phone_e164', 'phone', 'number'], $headers)) {
            throw ValidationException::withMessages(['file' => 'Include a phone, phone_e164, or number column in the header row.']);
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }
}
