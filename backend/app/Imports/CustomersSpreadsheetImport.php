<?php

namespace App\Imports;

use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\CustomerImportFailure;
use App\Models\Tag;
use App\Services\Customer\CustomerService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Row;

class CustomersSpreadsheetImport implements OnEachRow, WithChunkReading, WithHeadingRow
{
    /** The only customer details a file may fill in. Anything else, such as company_id, is ignored. */
    public const array COLUMNS = ['first_name', 'last_name', 'email', 'phone', 'address', 'status', 'total_spent'];

    /** @var array<string, string> */
    private readonly array $mapping;

    /** @var array<int, string> */
    private readonly array $bulkTagIds;

    private readonly int $companyId;

    public function __construct(private readonly CustomerImport $import)
    {
        $meta = $import->meta ?? [];
        $this->mapping = $meta['mapping'] ?? [];
        $this->bulkTagIds = $meta['bulk_tag_ids'] ?? [];
        $this->companyId = $import->company_id;
    }

    /* -------- Row by row -------- */
    public function onRow(Row $row): void
    {
        $rowIdx = $row->getIndex();
        $data = $row->toArray();

        try {
            DB::transaction(function () use ($data) {
                $payload = ['company_id' => $this->companyId];
                $customKv = [];
                $rowTags = [];

                foreach ($this->mapping as $sheetCol => $mappedTo) {
                    if (! array_key_exists($sheetCol, $data)) {
                        continue;
                    }
                    $value = $data[$sheetCol];

                    if (str_starts_with($mappedTo, 'custom:')) {
                        $customKv[Str::after($mappedTo, 'custom:')] = $value;
                    } elseif ($mappedTo === 'tags') {
                        $rowTags = array_filter(array_map('trim', explode(',', (string) $value)));
                    } elseif (in_array($mappedTo, self::COLUMNS, true)) {
                        $payload[$mappedTo] = $value;
                    }
                }

                /* Upsert customer (email as natural key) */
                $customer = null;
                if (! empty($payload['email'])) {
                    $customer = Customer::where('company_id', $this->companyId)
                        ->where('email', $payload['email'])
                        ->first();
                }
                $customer = $customer
                    ? tap($customer)->update($payload)
                    : Customer::create($payload);

                /* Custom fields */
                CustomerService::syncCustomVariables($customer, $customKv);

                /* Tags */
                $tagIds = Tag::query()->where('company_id', $this->companyId)->whereIn('uuid', $this->bulkTagIds)->pluck('id')->all();
                foreach (array_unique($rowTags) as $name) {
                    $tagIds[] = Tag::query()->firstOrCreate(['company_id' => $this->companyId, 'name' => $name])->id;
                }
                $customer->tags()->syncWithoutDetaching($tagIds);
            });

            $this->import->increment('imported_rows');
        } catch (\Throwable $e) {
            $this->import->increment('failed_rows');

            CustomerImportFailure::create([
                'customer_import_id' => $this->import->id,
                'row_number' => $rowIdx,
                'row_data' => $data,
                // A database error would show our tables to the person importing.
                'error' => $e instanceof QueryException ? 'This row could not be saved. Check it has a first name, a last name and a valid status.' : $e->getMessage(),
            ]);
        }
    }

    /* -------- Chunking keeps memory low -------- */
    public function chunkSize(): int
    {
        return 500;
    }
}
