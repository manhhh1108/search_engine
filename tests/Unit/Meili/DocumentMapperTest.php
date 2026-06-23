<?php

namespace Tests\Unit\Meili;

use App\Services\Meili\DocumentMapper;
use PHPUnit\Framework\TestCase;

class DocumentMapperTest extends TestCase
{
    private DocumentMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new DocumentMapper();
    }

    public function test_document_id_combines_table_name_and_value_id_with_double_underscore(): void
    {
        $this->assertSame('products__42', $this->mapper->makeDocumentId('products', 42));
    }

    public function test_document_id_sanitizes_unsafe_characters_in_table_name(): void
    {
        // Meilisearch primary key chỉ chấp nhận [a-zA-Z0-9_-].
        $this->assertSame('order_items__7', $this->mapper->makeDocumentId('Order Items', 7));
    }

    public function test_build_document_assembles_expected_shape(): void
    {
        $doc = $this->mapper->buildDocument(
            'products',
            'Sản phẩm',
            42,
            'iPhone 15 Pro',
            ['ten' => 'iPhone 15 Pro', 'mo_ta' => 'Điện thoại cao cấp']
        );

        $this->assertSame([
            'id' => 'products__42',
            'value_id' => 42,
            'table_name' => 'products',
            'table_label' => 'Sản phẩm',
            'label' => 'iPhone 15 Pro',
            'fields' => ['ten' => 'iPhone 15 Pro', 'mo_ta' => 'Điện thoại cao cấp'],
        ], $doc);
    }

    public function test_build_document_drops_null_and_empty_field_values(): void
    {
        $doc = $this->mapper->buildDocument(
            'products',
            'Sản phẩm',
            42,
            'iPhone',
            ['ten' => 'iPhone', 'mo_ta' => null, 'ghi_chu' => '']
        );

        $this->assertSame(['ten' => 'iPhone'], $doc['fields']);
    }
}
