# Báo cáo POC: Tích hợp Meilisearch vào Exment

- **Ngày:** 2026-06-18
- **Mục tiêu:** Đánh giá việc thay/bổ sung tìm kiếm của Exment bằng Meilisearch — về **tốc độ** và **chất lượng tìm kiếm** — so với MySQL hiện tại.

## 1. Bối cảnh

- Hệ thống: Laravel 10 + Exment 6.2.10, backend MySQL.
- Tìm kiếm Exment hiện tại chạy bằng `LIKE` trên MySQL:
  - Mặc định **prefix/forward** (`'từ%'`) — chỉ khớp từ ở **đầu** field.
  - Tùy chọn **substring/all** (`'%từ%'`) — khớp mọi vị trí nhưng **mất index → quét toàn bảng → chậm**.
- Global search lặp qua **từng bảng** (N query).

## 2. Đã thực hiện

| # | Hạng mục | Kết quả |
|---|---|---|
| 1 | Hạ tầng Meilisearch (Docker) + config + package PHP | ✅ |
| 2 | Indexer đẩy dữ liệu Exment vào 1 index gộp + commands `meili:index` / `meili:search` | ✅ |
| 3 | **Global search** (ô header + trang kết quả) chạy qua Meilisearch (có toggle bật/tắt) | ✅ |
| 4 | Bộ **benchmark** (seeder + command đo min/avg/p95) so MySQL vs Meilisearch | ✅ |
| 5 | **Autocomplete select_table** — ô chọn dữ liệu liên kết khi nhập liệu (demo bảng SoftFurnitureDB 24k) | ✅ |
| 6 | Unit test logic thuần (13 test) | ✅ |

Nguyên tắc: code đặt trong `app/` (services, commands, config, test); phần chạm UI Exment dùng **toggle** để A/B.

## 3. Kết quả TỐC ĐỘ (global search)

| Quy mô | MySQL | Meilisearch | Nhanh hơn |
|---|---|---|---|
| 5.000 dòng | 14 ms | 1.8 ms | ~8x |
| 50.000 dòng | 25 ms | 1.9 ms | ~13x |
| 200.000 dòng, 26 bảng, chế độ substring | **~9.600 ms (~10 giây)** | **~2.4 ms** | **~4.000x** |

→ MySQL **chậm dần theo dữ liệu**; Meilisearch **gần như phẳng**. Càng nhiều dữ liệu/bảng, khoảng cách càng giãn.

## 4. Kết quả CHẤT LƯỢNG

| Tình huống | MySQL | Meilisearch |
|---|---|---|
| Gõ đúng, từ ở đầu | ✅ | ✅ |
| Từ ở **giữa** câu | ❌ (forward) / chậm (all) | ✅ nhanh |
| **Gõ sai chính tả** (typo) | ❌ | ✅ |
| Gõ một phần / viết tắt | hạn chế | ✅ |
| Số query | N (mỗi bảng 1) | **1** |

→ Với MySQL phải **chọn**: nhanh (prefix) **hoặc** tìm tốt (substring). Meilisearch cho **cả hai**.

## 5. Hai chỗ đã áp dụng

1. **Global search** (ô tìm kiếm hệ thống + trang kết quả): 1 query, typo, full-text, nhanh ở mọi quy mô.
2. **Autocomplete select_table** (ô chọn dữ liệu liên kết khi nhập form — dùng hằng ngày): gõ một phần/gõ sai vẫn ra, tức thì dù bảng master lớn.

## 6. Kết luận

- Meilisearch **vượt trội rõ rệt** cả tốc độ (8x → ~4.000x tùy quy mô) lẫn chất lượng (typo, full-text).
- Lợi ích **rõ nhất khi dữ liệu lớn** và ở thao tác **nhập liệu hằng ngày** (ô chọn liên kết).
- POC chứng minh khả thi, không sửa logic gốc của Exment (dùng toggle để so sánh).

## 7. Lộ trình lên production (ước lượng ~1–1.5 tháng)

| Pha | Nội dung | Công |
|---|---|---|
| A | Hạ tầng prod + API key search-only | 1–2 ngày |
| B | Đồng bộ index real-time (data đổi → tự cập nhật) | 3–5 ngày |
| C | Tích hợp **không sửa vendor** (override trong `app/`) + permission | 2–3 ngày |
| D | Feature flag + fallback MySQL | 1 ngày |
| E | Relevance tuning + test + monitoring | 2–3 ngày |

## 8. Mở rộng tiềm năng (chưa làm)

Highlight từ khoá · Facet (lọc + đếm theo bảng) · Synonyms/viết tắt · Boosting relevance · "Did you mean" · Grid search từng bảng.
