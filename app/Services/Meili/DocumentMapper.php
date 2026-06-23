<?php

namespace App\Services\Meili;

/**
 * Map dữ liệu Exment (CustomValue) sang document của Meilisearch.
 *
 * Phần logic thuần (tạo id an toàn + lắp ráp document) tách riêng để unit-test.
 */
class DocumentMapper
{
    /**
     * Tạo primary key an toàn cho Meilisearch: "{table_name}__{value_id}".
     * Meilisearch chỉ chấp nhận ký tự [a-zA-Z0-9_-] cho primary key.
     */
    public function makeDocumentId(string $tableName, $valueId): string
    {
        $safe = strtolower($tableName);
        $safe = preg_replace('/[^a-z0-9_-]/', '_', $safe);

        return "{$safe}__{$valueId}";
    }

    /**
     * Map một CustomValue của Exment sang document Meilisearch.
     * Lấy giá trị đã resolve qua accessor (select_table -> label, date đã format...),
     * KHÔNG đọc thẳng JSON thô -> kết quả search khớp với Exment.
     *
     * @param  \Exceedone\Exment\Model\CustomValue  $record
     * @param  iterable  $columns  Các CustomColumn freeword của bảng
     * @return array<string,mixed>
     */
    public function map($record, iterable $columns, string $tableName, ?string $tableLabel): array
    {
        $fields = [];
        foreach ($columns as $column) {
            $value = $record->getValue($column, true);
            // Giá trị nhiều lựa chọn có thể là mảng -> gộp thành chuỗi cho dễ search.
            if (is_array($value)) {
                $value = implode(' ', array_filter($value, fn ($v) => $v !== null && $v !== ''));
            }
            $fields[$column->column_name] = $value;
        }

        return $this->buildDocument($tableName, $tableLabel, $record->id, $record->label, $fields);
    }

    /**
     * Lắp ráp document gửi lên Meilisearch.
     * Bỏ các field có giá trị null hoặc chuỗi rỗng.
     *
     * @param  array<string,mixed>  $fields
     * @return array<string,mixed>
     */
    public function buildDocument(
        string $tableName,
        ?string $tableLabel,
        $valueId,
        ?string $label,
        array $fields
    ): array {
        $cleanFields = array_filter($fields, function ($value) {
            return $value !== null && $value !== '';
        });

        return [
            'id' => $this->makeDocumentId($tableName, $valueId),
            'value_id' => $valueId,
            'table_name' => $tableName,
            'table_label' => $tableLabel,
            'label' => $label,
            'fields' => $cleanFields,
        ];
    }
}
