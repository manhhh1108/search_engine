# Kế hoạch đưa Meilisearch vào Global Search (POC → Production)

- **Ngày:** 2026-06-16
- **Bối cảnh:** POC đã chứng minh Meilisearch nhanh hơn MySQL ~8x (5k) → ~13.6x (50k) và tốt hơn về chất lượng (typo, full-text). Xem [spec POC](2026-06-16-meilisearch-exment-integration-design.md).

## 1. Công sức đã bỏ ra (POC — ĐÃ XONG)

| Hạng mục | Trạng thái |
|---|---|
| Hạ tầng Meilisearch (Docker) + config + package | ✅ |
| Indexer (DocumentMapper, ExmentIndexer) + command `meili:index` | ✅ |
| Search service + command `meili:search` | ✅ |
| Benchmark (seed + `exment:search-benchmark`) + số liệu | ✅ |
| Tích hợp UI thật qua toggle (sửa tạm vendor SearchController) | ✅ |
| Unit test logic thuần (13 test) | ✅ |

→ Ước lượng công POC: **~1.5–2 ngày công**. Mục tiêu POC là *đo & chứng minh*, không phải production.

## 2. Khoảng cách POC → Production (những gì còn THIẾU)

| Vấn đề | POC hiện tại | Cần cho production |
|---|---|---|
| **Sửa vendor** | Sửa thẳng `SearchController` (bị composer ghi đè) | Override trong `app/`, không đụng vendor |
| **Đồng bộ index** | Snapshot, phải chạy `meili:index` thủ công | Real-time: data đổi → index tự cập nhật |
| **Permission** | Header lọc theo quyền bảng; results page chưa lọc | Lọc đúng quyền (bảng + dòng) ở mọi đường |
| **Fallback** | Không có | Meili chết → tự fallback về MySQL |
| **Relevance** | Mặc định | Tuning ranking, synonyms, stopwords |
| **Ops** | Master key local | Key riêng theo env, monitoring, reindex định kỳ |

## 3. Kế hoạch triển khai (theo pha)

### Pha A — Hạ tầng & cấu hình production (≈1–2 ngày)
- Deploy Meilisearch (Docker prod hoặc managed), master key qua secret theo từng env.
- Tạo **API key search-only** cho app (không dùng master key ở runtime).
- Config `meilisearch.enabled` + health check khi boot.

### Pha B — Pipeline đồng bộ real-time (≈3–5 ngày) ⭐ khó nhất
- Hook vào event của CustomValue (saved/deleted) — qua observer hoặc event Exment.
- Đẩy việc cập nhật index vào **queue job** (không block request).
  - `saved` → map 1 record → `addDocuments`.
  - `deleted` → `deleteDocument(id)`.
- Xử lý thay đổi cấu hình: cột bật/tắt freeword, bảng bật/tắt `search_enabled`, xoá bảng → reindex phần liên quan.
- Giữ `meili:index --fresh` làm reindex toàn bộ + thêm reindex theo bảng.

### Pha C — Tích hợp search KHÔNG sửa vendor (≈2–3 ngày)
- Tạo controller trong `app/` **kế thừa** `Exceedone\Exment\Controllers\SearchController`, override `header()` + `getListItem()` (tái dùng `MeiliSearchService` đã có).
- Đăng ký route đè trong `app/Admin/routes.php` (`search/header`, `search/list`).
- **Permission**: chốt mức độ — (a) lọc theo quyền *bảng* (đơn giản), hay (b) quyền *dòng* (lưu role/user được phép vào document rồi filter — nặng hơn).

### Pha D — Feature flag & fallback (≈1 ngày)
- Toggle `enabled` (đã có mẫu).
- Try/catch: Meili lỗi/timeout → fallback `searchValue` MySQL → search không bao giờ chết.

### Pha E — Chất lượng & vận hành (≈2–3 ngày)
- Tuning: thứ tự `searchableAttributes`, ranking rules, synonyms, stopwords, mức typo.
- Test integration (skip nếu Meili không chạy), monitoring, cron reindex an toàn (nightly).
- Tài liệu vận hành.

### Tổng ước lượng: **~9–14 ngày công** (≈ 2–3 tuần 1 người).

## 4. Quyết định cần chốt trước khi làm

1. **Mức permission**: bảng-level (nhanh) hay dòng-level (đúng tuyệt đối, tốn công)?
2. **Phạm vi**: chỉ global search, hay cả grid search từng bảng (Pha sau)?
3. **Hạ tầng**: self-host Docker hay Meilisearch Cloud?
4. **Hướng mã nguồn**: giữ trong `app/` (khuyến nghị), fork nội bộ, hay PR upstream?

## 5. Thứ tự đề xuất
A → B → C → D → E. Pha B (đồng bộ real-time) là rủi ro/công sức lớn nhất, nên làm sớm và kỹ. Trước khi vào Pha B, chốt mục #1 và #2 ở trên vì chúng ảnh hưởng cấu trúc document.
