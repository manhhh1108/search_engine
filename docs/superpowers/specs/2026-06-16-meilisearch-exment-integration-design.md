# Meilisearch ↔ Exment — Tích hợp & Benchmark Global Search

- **Ngày:** 2026-06-16
- **Trạng thái:** Giai đoạn 1 đã hoàn tất & verify (global search qua Meilisearch chạy được). Giai đoạn 2 (benchmark) chưa làm.
- **Mục tiêu tổng:** Benchmark/POC đo hiệu năng **global search** (ô tìm kiếm header) giữa MySQL hiện tại của Exment và Meilisearch.

## Bối cảnh

Dự án Laravel 10 + Exment 6.1.0, backend MySQL.

Global search hiện tại (`vendor/.../Controllers/SearchController.php`):
- `header()` lặp qua **mọi** custom table `search_enabled`, mỗi bảng chạy **một query MySQL** riêng (`$table->searchValue($q)`) → điểm nghẽn O(số bảng).
- Trang kết quả `/search/list` cũng gọi `searchValue` per-table có phân trang.

`laravel/scout` đã có sẵn (Exment phụ thuộc) nhưng chưa có search engine nào được tích hợp.

## Quyết định

- **Hướng A:** Artisan command độc lập + service riêng, **không sửa code vendor Exment**. Tất cả nằm trong `app/`, `config/`, `database/`, `docker-compose.yml`.
- **Một index gộp** `exment_global`, filter theo `table_name` → đúng tinh thần global search 1 query.
- Meilisearch chạy bằng **Docker**.
- Phạm vi so sánh: **global search toàn hệ thống**.
- Nguồn dữ liệu: các custom table `search_enabled` **đang có sẵn**.

## Hai giai đoạn

- **Giai đoạn 1 (làm trước):** Tích hợp Meilisearch vào Exment — đẩy data Exment vào Meilisearch và search được.
- **Giai đoạn 2 (sau):** Command benchmark + seed data giả so MySQL vs Meilisearch.

---

## Giai đoạn 1 — Thiết kế

### 1. Hạ tầng
- `docker-compose.yml`: Meilisearch v1.x, port `7700`, `MEILI_MASTER_KEY`, volume `./storage/meili_data`.
- `.env`: `MEILISEARCH_HOST=http://127.0.0.1:7700`, `MEILISEARCH_KEY=...`.
- `config/meilisearch.php`: host, key, index name (`exment_global`), batch size.
- `composer require meilisearch/meilisearch-php`.

### 2. `DocumentMapper` (`app/Services/Meili/DocumentMapper.php`) — hàm thuần
CustomValue → document Meilisearch:
```
{
  id: "{table_name}__{value_id}",   // chỉ [a-z0-9_-]
  value_id, table_name, table_label,
  label,
  fields: { <cột index_enabled & freeword_search> }
}
```
Đây là phần TDD chính.

### 3. `ExmentIndexer` (`app/Services/Meili/ExmentIndexer.php`)
- Lấy danh sách bảng search-enabled (cùng tiêu chí `SearchController::getSearchTargetTable`: có cột `index_enabled` + `freeword_search`).
- Chunk qua custom values từng bảng → map → `addDocuments` theo batch vào index `exment_global`.
- Index settings: `searchableAttributes` (label + field values), `filterableAttributes=['table_name']`, `primaryKey='id'`.

### 4. `MeiliSearchService` (`app/Services/Meili/MeiliSearchService.php`)
- `search($q, $limit, $tableName=null)`: **một** query tới `exment_global`, trả hits (`table_name`, `value_id`, `label`).

### 5. Artisan commands (`app/Console/Commands/`)
- `meili:index {--fresh}`: chạy indexer (tạo lại index nếu `--fresh`).
- `meili:search {query}`: test nhanh, in hits + thời gian.

### Luồng dữ liệu
custom_value tables (MySQL) → `meili:index` → ExmentIndexer + DocumentMapper → index `exment_global` → `meili:search "từ khóa"` → MeiliSearchService → hits.

### Xử lý lỗi
Ping kiểm tra kết nối; báo rõ khi thiếu host/key; bỏ qua bảng không có cột searchable; cảnh báo bảng rỗng.

### Testing
TDD cho `DocumentMapper` và logic lọc bảng searchable. Test indexer/search là integration test, tự skip nếu Meilisearch không kết nối được.

---

## Giai đoạn 2 — Benchmark (ĐÃ LÀM)

- `bench:seed {count} {--clean}`: seed/clean record giả trong bảng `information` (title prefix `[BENCH]`).
- `BenchmarkStats::summarize()`: min/avg/p95 (TDD).
- `exment:search-benchmark {--rounds} {--warmup} {--queries} {--no-index}`: reindex Meilisearch rồi đo đường MySQL (`searchValue` loop) vs Meilisearch (1 query).

### Kết quả CÔNG BẰNG (5000 records, 30 rounds, 3 bảng search-enabled)

> Lưu ý: Exment freeword search là **prefix match** (`LIKE 'từ%'`). Seeder đặt từ khoá ở ĐẦU title
> để MySQL tìm được; cả 2 đường đều trả 10 hits/query → apples-to-apples.

| | MySQL | Meilisearch |
|---|---|---|
| avg | 14.25 ms | 1.76 ms |
| p95 | 17.48 ms | 3.95 ms |

→ **Meilisearch nhanh hơn ~8.1 lần** (theo avg). Speedup từng query: 4–11x.

(Bản benchmark đầu tiên không hợp lệ: title seed bắt đầu bằng `[BENCH]` nên MySQL prefix-search
trả 0 kết quả còn Meili trả 10 — đã sửa seeder để từ khoá ra đầu.)

### Toggle UI thật (đã sửa trong vendor Exment, reversible)
`SearchController::header()` thêm nhánh: `MEILISEARCH_GLOBAL_SEARCH=true` -> chạy Meilisearch, `false` -> MySQL gốc.
Revert: `git -C vendor/exceedone/exment checkout -- src/Controllers/SearchController.php`.
