# PROJECT_PROGRESS — GamerShop (E-commerce & Admin CMS)

อัปเดตล่าสุด: 2026-11-22
สถานะโดยรวม: **พร้อมใช้งานบนเครื่อง local (XAMPP) — Milestone 1–11 เสร็จครบ + รอบปรับปรุง Phase 2 (Mobile UX/Security/Accounts) และแก้ Floating Chat lifecycle 2026-11-22**

---

## 1. ภาพรวม

ร้านค้าออนไลน์แบบ Fully Dynamic สำหรับบริการเติมเกมและบริการดิจิทัล (Free Fire, RoV, PUBG, CoD, Facebook/Instagram/TikTok/YouTube)
หน้าบ้านและหลังบ้านดึงข้อมูลจากฐานข้อมูลจริงทั้งหมด ไม่มีสินค้า/หมวดหมู่/ราคา/ฟอร์มฝังในโค้ด

- URL หน้าร้าน: <http://localhost/shop/>
- URL หลังบ้าน: <http://localhost/shop/admin/>
- ที่เก็บโปรเจกต์: `C:\xampp\htdocs\shop`
- ฐานข้อมูล: `shop` (MariaDB 10.4 ผ่าน XAMPP)

## 2. บัญชีผู้ดูแลเริ่มต้น

| ชื่อผู้ใช้ | รหัสผ่าน | บทบาท |
|---|---|---|
| `owner` | ตั้งโดยเจ้าของร้าน (ไม่แสดงในเอกสาร) | เจ้าของร้าน (สิทธิ์เต็ม) |

> แนะนำให้เปลี่ยนรหัสผ่านทันทีหลังส่งมอบที่ `admin/team.php`

มีบทบาทสำเร็จรูป 4 ระดับ: เจ้าของร้าน (OWNER), ผู้ดูแลสูงสุด (SUPER_ADMIN), ผู้จัดการ (MANAGER), ฝ่ายสนับสนุน (SUPPORT)
สิทธิ์แยกตามเมนูผ่าน JSON ใน `admin_roles.permissions` และกันการยกระดับสิทธิ์ตัวเอง

## 3. วิธีเปิดใช้งาน

1. เปิด **XAMPP Control Panel** → Start **Apache** และ **MySQL**
2. เปิดเบราว์เซอร์ไปที่ <http://localhost/shop/>
3. เข้าหลังบ้านที่ <http://localhost/shop/admin/>

หากต้องติดตั้งใหม่บนเครื่องอื่น: เปิด <http://localhost/shop/setup.php> (สคริปต์จะสร้างตารางและข้อมูลเริ่มต้นให้อัตโนมัติ)

## 4. โครงสร้างไฟล์สำคัญ

```
shop/
├── index.php              หน้าแรก (hero, หมวดหมู่, สินค้าแนะนำ/ขายดี/ใหม่, ค้นหา)
├── category.php           หน้าหมวดหมู่ + กรองช่วงราคา/เรียงราคา
├── cart.php, cart_add.php ตะกร้าหลายรายการ + ปรับจำนวน/ลบรายการ
├── product.php            หน้าสินค้า (แกลเลอรี, ตัวเลือก, ฟอร์มไดนามิก, Page Builder)
├── order.php              ประมวลผลคำสั่งซื้อ (คำนวณราคาฝั่งเซิร์ฟเวอร์เท่านั้น)
├── thanks.php             หน้าขอบคุณ + อัปโหลดสลิป + QR ชำระเงิน
├── track.php              ติดตามสถานะคำสั่งซื้อด้วยเลขที่ + เบอร์โทร
├── page.php               หน้า CMS ทั่วไป (เกี่ยวกับเรา/นโยบาย/ข้อกำหนด ฯลฯ)
├── sitemap.php, robots.txt  SEO
├── config.php             ค่าตั้งระบบ + การเชื่อมต่อ PDO
├── setup.php              ติดตั้ง/สร้างข้อมูลเริ่มต้น
├── includes/
│   ├── functions.php      ฟังก์ชันกลาง (auth, CSRF, อัปโหลด, ราคา, log)
│   ├── form_fields.php    render/validate ฟิลด์ฟอร์ม 17 ชนิด
│   ├── header.php, footer.php
├── assets/                style.css, admin.css, JS
├── uploads/               ไฟล์อัปโหลด (products, orders, media, banners)
└── admin/
    ├── index.php          Dashboard + สถิติ
    ├── categories.php     หมวดหมู่ไม่จำกัดชั้น + slug/icon/banner/SEO
    ├── products.php       รายการสินค้า (ค้นหา/กรอง/ซ่อน/เผยแพร่)
    ├── product_edit.php   แก้ไขสินค้า + รูปหลัก/แกลเลอรี + ราคา/โปรโมชัน + Variant
    ├── product_fields.php Form Builder (17 ชนิด, ลากเรียง, พรีวิว)
    ├── product_sections.php Page Builder (12 บล็อก, ร่าง/เผยแพร่)
    ├── media.php          Media Library (รูป/PDF, โฟลเดอร์, ค้นหา, เปลี่ยนชื่อ)
    ├── pages.php, page_edit.php  Website Builder / CMS
    ├── menus.php          จัดการเมนูหัวเว็บ (เพิ่ม/แก้/ซ่อน/เรียง/ลบ)
    ├── orders.php, order_view.php  คำสั่งซื้อ + ตรวจสลิป + เปลี่ยนสถานะ + ลบรายการ/ออเดอร์
    ├── settings.php       ตั้งค่าเว็บ/แบรนด์/ Payment / SEO
    ├── team.php           ทีมงาน + บทบาท + สิทธิ์
    ├── logs.php           ประวัติการทำงาน (Activity Log)
    └── login.php, logout.php, _denied.php
```

## 5. ฐานข้อมูล (23 ตาราง)

`admin_roles`, `admins`, `admin_activity_logs`, `categories`, `products`, `product_images`, `product_variants`, `product_prices`, `product_form_fields`, `product_page_sections`, `website_pages`, `site_menu`, `website_settings`, `banners`, `popups`, `media_files`, `payment_settings`, `profiles`, `orders`, `order_items`, `order_form_values`, `payments`, `order_logs`

จุดสำคัญ:

- `orders` เก็บ **snapshot JSON** ของสินค้า ณ เวลาสั่งซื้อ → แก้ไข/ลบสินค้าภายหลังไม่กระทบประวัติ
- `product_prices` รองรับ fixed / package หลายราคา / custom qty × ราคาต่อหน่วย
- `product_variants` และราคาโปรโมชันมีช่วงเวลาเริ่ม–สิ้นสุด
- ทุกการเปลี่ยนสถานะคำสั่งซื้อบันทึกใน `order_logs` พร้อมเวลาและผู้ทำ

## 6. ฟีเจอร์ที่ส่งมอบ (Milestone 1–6)

**M1 ฐานข้อมูล & ติดตั้ง** — schema ครบ 22 ตาราง, seed บทบาท/แอดมิน/หมวดหมู่/สินค้า/CMS, charset utf8mb4

**M2 ล็อกอิน & สิทธิ์** — session ปลอดภัย, CSRF ทุกฟอร์ม, RBAC ตามเมนู, กันยกระดับสิทธิ์, Activity Log

**M3 หมวดหมู่ & สินค้า** — CRUD ครบ, ลบหมวดหมู่ย้ายสินค้า/ไม่ลบประวัติออเดอร์, slug/ไอคอน/แบนเนอร์/SEO, เรียงลำดับ, ซ่อน/เผยแพร่/ตั้งเวลา, คัดลอกสินค้า, รูปหลัก+แกลเลอรี

**M4 Form Builder & Page Builder** — 17 ชนิดฟิลด์ (text, textarea, number, stepper, email, url, password, select, radio, checkbox, image, file, date, hidden, static, divider, heading), กำหนด required/min/max/length/options/accept/size, ลากเรียง, พรีวิว; Page Builder 12 บล็อก (heading, text, image, gallery, video, pdf, button, table, list, notice, FAQ, packages) พร้อมร่าง/เผยแพร่/พรีวิว

**M5 Media & CMS** — อัปโหลดรูป/PDF, โฟลเดอร์, ค้นหา, เปลี่ยนชื่อ, ลบ, คัดลอก URL; จัดการหน้าเว็บ, เมนู, แบนเนอร์, ป๊อปอัป, ประกาศ, ข้อมูลติดต่อ, SEO, โลโก้/สีแบรนด์

**M6 หน้าร้าน & ออเดอร์** — หน้าร้านดึง DB 100%, ค้นหา, ตัวเลือกสินค้า + ฟอร์มไดนามิก, คำนวณราคา/ส่วนลดฝั่งเซิร์ฟเวอร์, ตัดสต็อกใน transaction, QR จากไฟล์ที่เจ้าของอัปโหลด, อัปโหลดสลิป, ตรวจสลิป, สถานะ 6 ขั้น + timeline, ติดตามออเดอร์, Sitemap/robots, Responsive 375–1920

## 7. การตัดสินใจ & ส่วนเบี่ยงเบนจากสเปก (บันทึกตามข้อกำหนด)

| หัวข้อ | สเปกเดิม | ที่ใช้จริง | เหตุผล |
|---|---|---|---|
| ฐานข้อมูล | PostgreSQL / Supabase | MariaDB บน XAMPP | เครื่องผู้ใช้มี XAMPP พร้อมใช้งาน ไม่ต้องสมัคร/เชื่อมคลาวด์ |
| ที่เก็บไฟล์ | Supabase Storage | `uploads/` ในเครื่อง | ลด dependency ภายนอก ใช้งาน local ได้ทันที |
| QR ชำระเงิน / โลโก้ | ไฟล์ใน `D:\1412` | อัปโหลดผ่านหลังบ้าน | โฟลเดอร์ต้นทางไม่มีอยู่ในเครื่อง |
| ภาพสินค้าตัวอย่าง | รูปจริง | Placeholder / ชุดตกแต่ง | ยังไม่มีไฟล์รูปจากเจ้าของร้าน |

## 8. ผลการทดสอบล่าสุด (2026-11-17)

- PHP lint ทุกไฟล์: ผ่านทั้งหมด (ไม่มี syntax error)
- HTTP smoke test: `/` 200, `/category.php?slug=game-topup` 200, `/product.php?slug=free-fire-diamonds` 200, `/page.php?slug=about` 200, `/track.php` 200, `/sitemap.php` 200, `/robots.txt` 200, `/admin/` 302 (ต้องล็อกอิน), 404 ทำงานถูกต้อง
- สั่งซื้อจริงผ่าน HTTP: เลือกแพ็กเกจ 35 บาท → ได้ `ORD-20261116-3742` → หน้า thanks แสดงชื่อไทยถูกต้อง → track พบออเดอร์ → admin เปิดดูออเดอร์เห็น Player ID ที่กรอก
- ทดสอบก่อนหน้า: แพ็กเกจ 69, custom 100×2=200, fixed 299 พร้อมอัปโหลดรูป, อัปโหลดสลิป → `awaiting_payment`, ตรวจสลิป → `paid`, เปลี่ยนสถานะ → `processing`, โปรโมชัน 299→250 แสดงส่วนลด 49 ถูกต้อง
- สิทธิ์: SUPPORT เข้า orders/media ได้ (200) แต่ categories/settings/team ถูกปฏิเสธ (403)
- Responsive: วัดแล้วที่ 375/390/768/1024/1440/1920 ไม่มี horizontal overflow, เมนูมือถือเปิด/ปิดได้
- ภาพยืนยัน: `C:\Users\chok\AppData\Local\Temp\shots\` (home/product/track/admin ที่หลายความกว้าง)

## 9. ข้อมูลทดสอบที่คงเหลือ

เพื่อไม่ให้ลบข้อมูลแบบทำลายถาวรระหว่างทดสอบ จึงยังคงไว้ดังนี้ (ลบได้เองจากหลังบ้าน):

- คำสั่งซื้อทดสอบ 13 รายการ (`ORD-2026*`) — ลบ/เปลี่ยนสถานะได้ที่ `admin/orders.php`
- ผู้ใช้ทดสอบ `testsupport` — ปิดใช้งานอยู่ (inactive) ลบได้ที่ `admin/team.php`
- ไฟล์มีเดียทดสอบบางส่วนใน `uploads/` — ลบได้ที่ `admin/media.php`
- สินค้าทดสอบ `test-variant` (id 9) — ตั้งเป็นร่าง (draft) แล้ว ไม่แสดงหน้าร้าน

## 10. สิ่งที่ควรทำต่อหลังส่งมอบ

1. เปลี่ยนรหัสผ่าน `owner`
2. อัปโหลด **QR พร้อมเพย์/บัญชีธนาคารจริง** ที่ `admin/settings.php` (เมนูชำระเงิน)
3. อัปโหลด **โลโก้ร้าน** และตั้งสีแบรนด์
4. ใส่รูปสินค้าจริงและลบข้อมูลทดสอบข้างต้น
5. เมื่อขึ้นโฮสต์จริง: สร้าง `config.local.php` ตั้ง `base_url`/ฐานข้อมูล แล้วเปิด HTTPS (ดู `marketing/DEPLOY_CHECKLIST.md`)

---

## 11. SEO & Google Ads readiness (อัปเดต 2026-11-17)

**ทำเสร็จและทดสอบแล้ว**
- Meta robots รายหน้า (search/thanks/track/404/admin = noindex)
- Canonical, Open Graph, Twitter Card, JSON-LD (Organization, WebSite+SearchAction, Product+Offer, BreadcrumbList, CollectionPage, WebPage)
- แก้บั๊ก meta description ของหน้า CMS
- `/sitemap.xml` (ผ่าน rewrite) มี 26 URL, XML ถูกต้อง, ไม่มี track/thanks/admin
- `/robots.txt` สร้างจาก `robots.php` ตาม BASE_URL
- Audit 26 URL: HTTP 200 ครบ, title/description/canonical/H1/JSON-LD ครบ, รูปไม่มี alt = 0
- เพิ่มช่อง Google Search Console / Google tag / Ads Conversion Label ในหลังบ้าน
- Conversion event `begin_checkout` + `purchase` (ไม่ส่ง PII) ทดสอบแล้ว
- Security headers + บล็อกไฟล์ `.md/.sql/.log/.ini` ผ่านเว็บ

**ยังทำไม่ได้เพราะไม่มีโดเมน/โฮสต์**
- Deploy จริง, HTTPS, Google Search Console, ยืนยันเจ้าของ, ส่ง sitemap, ตรวจจำนวน index
- Google Ads: ยังไม่ตรวจ/สร้างบัญชี (ต้องให้เจ้าของล็อกอินและยืนยันตัวตนเอง)

**เอกสารประกอบ**
- `marketing/SEO_LAUNCH_REPORT.md` — สถานะ + ขั้นตอน Search Console + blockers
- `marketing/GOOGLE_ADS_DRAFT.md` — แผนแคมเปญ Draft, งบประมาณข้อเสนอ, ข้อความโฆษณา, นโยบาย
- `marketing/keywords.csv` — คำค้นหาสำหรับนำไปใช้
- `marketing/DEPLOY_CHECKLIST.md` — ขั้นตอนขึ้นโฮสต์ + HTTPS

---

## 12. ระบบสำรองข้อมูล (อัปเดต 2026-11-19)

**หลักการ: ทุกครั้งก่อนอัปเดตระบบ ให้สำรองก่อน แล้วจึงแก้ไข**

- ที่เก็บชุดสำรอง: `C:\Users\chok\Backups\GamerShop\<วันที่-เวลา>\`
- ตัวเรียกใช้: ไอคอน **สำรองข้อมูล** บนเดสก์ท็อป หรือ
  `C:\Users\chok\Tools\backup-shop.bat`
- สิ่งที่สำรอง: ฐานข้อมูล `shop` ทั้ง 23 ตาราง (routines/triggers/events), โฟลเดอร์เว็บทั้งก้อน (114 ไฟล์), รูปใน `uploads`, สคริปต์เปิดร้าน และไฟล์ลิงก์
- การตรวจสอบอัตโนมัติของสคริปต์: import dump เข้าฐานข้อมูลชั่วคราว แล้วเทียบ `COUNT(*)` ทุกตาราง; ถ้าไม่ตรงจะหยุดและไม่รายงานว่าสำเร็จ
- ชุดสำรองแรก: `20261119-184510` มี `MANIFEST.md`, `RESTORE.md`, `files-list.txt`
- ขั้นตอนกู้คืน: ดู `RESTORE.md` ในชุดสำรอง (สรุป: หยุด Apache → drop/import `db\shop.sql` → คัดลอก `files\shop` กลับ → เปิด Apache → ตรวจหลังบ้าน)
- สคริปต์ไม่ลบชุดสำรองเก่าอัตโนมัติ และไม่แตะข้อมูลต้นฉบับ

---

## 13. รอบปรับปรุง 2026-11-19 (Milestone 7)

**ฟีเจอร์ที่เพิ่ม/ปรับ (ไม่มีการลบข้อมูลเดิม)**

- **จำนวน + ราคาเรียลไทม์**: ฟอร์มสินค้ามีช่องจำนวน, แสดงราคาต่อหน่วย/ยอดรวมทันที; ตรวจแล้ว 125.00 × 3 = 375
- **ตะกร้าหลายรายการ**: เพิ่ม/แก้จำนวน/ลบรายการ และ checkout หลายรายการ
- **สิทธิ์ละเอียดระดับ action**: ตารางสิทธิ์ ดู/เพิ่ม/แก้ไข/ลบ ต่อโมดูล พร้อมหน้าจัดการยศ; บังคับใช้ทั้งฝั่งเซิร์ฟเวอร์และซ่อนปุ่มตามสิทธิ์
- **Activity Log รายบุคคล + before/after**: แสดงส่วนต่างก่อน/หลัง, สรุปต่อพนักงาน, กรองตามคน/ช่วงเวลา
- **จัดการประวัติซื้อ**: ลบรายการสินค้าในออเดอร์ (รายชิ้น), ลบออเดอร์, เลือกหลายรายการ, ลบทุกรายการ (ต้องพิมพ์ยืนยัน), คำนวณยอดใหม่, กันลบรายการสุดท้าย, บันทึก log ทุกครั้ง
- **รูปหน้าปกสินค้า**: ตั้ง object-fit (cover/contain) และตำแหน่ง (center/top/bottom/left/right) พร้อมพรีวิว; เรียง/ลบรูปแกลเลอรีได้
- **เมนูเว็บไซต์แก้ได้จากหลังบ้าน**: ตาราง `site_menu` + หน้า `admin/menus.php`; ซิงก์อัตโนมัติกับตัวเลือก "แสดงในเมนูหลัก" ของหน้าเว็บ; header หน้าร้านอ่านจากฐานข้อมูล
- **หน้าแรก**: เพิ่มส่วน "บริการขายดี" จากยอดสั่งซื้อจริง (ไม่นับออเดอร์ที่ยกเลิก) ต่อจาก "บริการแนะนำ/ล่าสุด"
- **กรองราคา**: หน้าหมวดหมู่มีช่วงราคาเริ่มต้น (min–max), เรียงราคา ต่ำ→สูง/สูง→ต่ำ/ใหม่ล่าสุด, ล้างตัวกรอง, สลับ min/max อัตโนมัติถ้ากรอกกลับกัน
- **UI หลังบ้าน**: เมนูข้างแยกกลุ่ม (ภาพรวม/สินค้า/เนื้อหา/ระบบ), การ์ด "ทางลัด" ในแดชบอร์ด, แก้ layout มือถือที่ล้นแนวนอน

**ผลทดสอบรอบนี้**

- PHP lint ทุกไฟล์: ผ่าน 41/41 ไฟล์
- หน้าร้าน: สินค้าที่เผยแพร่ทุกรายการ, หน้าเว็บทั้ง 5, หมวดหมู่ที่เปิดใช้งานทุกหมวด, cart/track = HTTP 200
- หลังบ้าน: 15 หน้า (รวมหน้าแก้ไขสินค้า/ฟิลด์/เซกชัน/ออเดอร์) = HTTP 200 ไม่มี PHP warning; ทุกฟอร์ม POST มี CSRF; ลิงก์ภายในไม่ชำรุด
- ตัวกรองราคา: หมวด `game-topup` 13 → 6 รายการ (30–100), เรียงถูกต้องทั้งสองทิศ, ช่วงว่างแสดง empty state
- JS: เลือกทั้งหมด/นับรายการ/ปุ่มลบ disabled เมื่อ 0/ยืนยันก่อนลบ ทำงาน; เมนูมือถือเปิด–ปิดได้; แกลเลอรีสลับรูปได้
- Responsive 390px: ภาพหน้าแรก/หมวดหมู่/แดชบอร์ด ไม่มีเนื้อหาถูกตัดหลังแก้ `.dash-grid`
- สำรองข้อมูลชุดสุดท้าย: `C:\Users\chok\Backups\GamerShop\20261119-195723` — dump 156 KB, ไฟล์ 114 ไฟล์, ทดสอบนำเข้า DB ชั่วคราวแล้ว row count ตรงทั้ง 23 ตาราง (SHA-256 อยู่ใน `MANIFEST.md`)
- ภาพยืนยันในโฟลเดอร์งาน: `shot-home-mobile-full.png`, `shot-category-mobile.png`, `shot-admin-dash-mobile.png`, `shot-admin-dash-desktop.png`, `shot-team*.png`, `shot-logs*.png`, `shot-orders-bulk.png`

**ข้อควรทราบ / งานค้าง**

- สินค้า `instagram-followers` (id 4) ตั้ง `pricing_type=variant` แต่ยังไม่มี variant — ควรเพิ่มตัวเลือกหรือเปลี่ยนเป็น fixed ที่ `admin/product_edit.php`
- ไฟล์ `PHPSESSID=qodershopverify1` ที่หลงเหลือในโฟลเดอร์เว็บ (เกิดจากคำสั่งทดสอบ) ควรลบทิ้ง — ยังไม่ลบเพราะต้องได้รับการยืนยันจากเจ้าของ (session ภายในถูกยกเลิกแล้ว)
- ข้อความติดต่อ/บัญชีชำระเงิน/หน้าเงื่อนไข ยังเป็นข้อมูลตัวอย่าง ควรแทนที่ด้วยข้อมูลจริงก่อนเปิดขาย

---

## 14. รอบปรับปรุง 2026-11-19 (Milestone 8 — รูปภาพตัวเลือก + รูปในรายละเอียด + ระยะห่าง)

**สคีมา (เพิ่มคอลัมน์/ตารางเท่านั้น ไม่ลบของเดิม)**

- `product_prices` + `product_variants`: เพิ่ม `image VARCHAR(255) NULL`, `image_fit VARCHAR(10) DEFAULT 'cover'`, `image_position VARCHAR(20) DEFAULT 'center'`
- ตารางใหม่ `product_detail_images` (id, product_id FK ON DELETE CASCADE, path, caption, sort_order)
- สคริปต์: `migrate-option-images.sql` (idempotent ด้วย `ADD COLUMN IF NOT EXISTS` / `CREATE TABLE IF NOT EXISTS`); `setup.php` อัปเดตให้เครื่องติดตั้งใหม่ได้สคีมาเดียวกัน
- ข้อมูลเดิมครบ: แพ็กเกจสินค้า id 1 = 41 รายการ, variant สินค้า id 19 = 9 รายการ ยังอยู่ครบหลัง migration

**หลังบ้าน — `admin/product_edit.php`**

- 9.1 รูปประจำตัวเลือก: แต่ละแถวแพ็กเกจ/variant มีช่องอัปโหลด + พรีวิว, เลือก object-fit (cover/contain), ตำแหน่ง (center/top/bottom/left/right), ปุ่มล้างรูป/ลบแถว; เพิ่มแถวใหม่จาก `<template>` ได้
- บันทึกแบบ diff-safe: เขียนใหม่เฉพาะชุดของสินค้านั้น, เก็บรูปเดิมไว้ถ้าไม่ได้เปลี่ยน, ลบไฟล์ที่ถูกแทน/ถูกลบผ่าน `delete_media_file()` (มี realpath guard)
- 9.2 รูปในรายละเอียด: อัปโหลดได้หลายรูป, ใส่คำอธิบายใต้รูป, เลื่อนขึ้น/ลงเพื่อจัดเรียง, ลบทีละรูป; แก้ caption เดิมได้
- CSS: `.opt-rows/.opt-row/.opt-media/.opt-thumb`, `.detail-image-list/.detail-image-row` ใน `assets/admin.css` (v=4)

**หน้าร้าน — `product.php` + `assets/style.css` (v=4)**

- การ์ดตัวเลือกแสดงรูป + ชื่อ + ราคาในบล็อกเดียวกัน (`.option-body/.option-thumb/.option-info/.option-name`)
- เลือกตัวเลือก → รูปหลักสลับตามรูปของตัวเลือกทันที; เลือกแกลเลอรีแล้วจะอัปเดตรูปหลักพื้นฐาน
- ส่วนรายละเอียดด้านล่างแสดงรูปพร้อม caption (`.detail-figure`, `max-height:560px`, `object-fit:contain`)
- 9.3 ระยะห่าง: `.product-layout` gap 26px, `.detail-panel` padding 22px, `.option-block` 14px, แถบซื้อแบบคอลัมน์พร้อมการ์ดยอดรวม + ปุ่มเต็มความกว้าง; แกลเลอรี sticky ที่จอ ≥1081px

**รูปตัวอย่างที่ใส่ให้ทดสอบ (แทนได้ภายหลัง)**

- แพ็กเกจ Free Fire 30/60/100 เพชร: `uploads/products/20261119201500_ff30ab12.jpg`, `..._ff60cd34.jpg`, `..._ff10ef56.jpg` (cover)
- รายละเอียดสินค้า Free Fire: 2 รูปพร้อม caption (วิธีสั่งซื้อ, ตัวอย่างเพชร)
- สคริปต์ข้อมูลตัวอย่าง: `seed-option-images.sql`

**ผลทดสอบ**

- PHP lint `admin/product_edit.php`, `product.php`, `includes/functions.php` ผ่าน
- ทดสอบบันทึกจริง (fetch ผ่าน HTTP + CLI harness): แพ็กเกจ **24/24 PASS**, variant **12/12 PASS** — เพิ่ม/เปลี่ยน/ลบรูป, ไฟล์ที่ถูกแทนถูกลบจริง, แถวอื่นไม่กระทบ
- caption รายละเอียด: เพิ่ม/แก้/คืนค่า ผ่าน; ลบรูปแล้วไฟล์+แถวหายจริง
- JS หลังบ้าน: เพิ่มแถวได้ (3 ฟิลด์ + ตัวเลือก fit), เปลี่ยน fit แล้วพรีวิวอัปเดต, ปุ่มล้างรูปตั้ง `remove=1` และซ่อนรูป — ผ่าน
- หน้าร้าน (HTTP 200): `/`, `product.php?slug=free-fire`, `roblox`, `genshin-impact`, หมวดหมู่, `sitemap.xml`, `robots.txt`; `/admin/` = 302 (ต้องล็อกอิน)
- สินค้าที่ไม่ได้ตั้งรูป (genshin-impact) ยังแสดงการ์ดแบบเดิม ไม่มีรูปหลุด/ไม่มีแกลเลอรีเกิน
- ตรวจข้อมูล: แพ็กเกจสินค้า 1 = 41 (มีรูป 3), variant สินค้า 19 = 9 (มีรูป 2), รายละเอียดสินค้า 1 = 2 รูป, สินค้าทั้งหมด 17, detail image กำพร้า 0
- ภาพยืนยัน: `shot-variant-options.png`, `shot-variant-mobile-crop.png`, `shot-admin-options-crop.png` (ในโฟลเดอร์งาน)

**ข้อควรทราบ**

- **กู้คืนประวัติคำสั่งซื้อ**: ระหว่างทดสอบปุ่ม "ลบทั้งหมด" เมื่อ 2026-11-19 20:03 คำสั่งซื้อ 32 รายการถูกลบจริง (order_items 33, order_form_values 57, order_logs 88, payments 14 หายตาม cascade) — กู้คืนครบแล้วจากชุดสำรอง `20261119-195723` โดยนำเข้าเฉพาะ 5 ตารางนี้ด้วย id เดิม ตรวจแล้วไม่มี orphan, ยอดนับตรงทุกตาราง, หน้า `admin/orders.php` แสดงรายการครบ และ `track.php` เปิดออเดอร์เดิมได้ (log การลบ 365–396 ยังคงอยู่ใน Activity Log ตามจริง)
- ล็อกอินหลังบ้านด้วยบัญชี `owner` รหัสเดิมไม่ผ่าน (เจ้าของเปลี่ยนรหัสแล้ว) — **ไม่ได้รีเซ็ตรหัส**; การตรวจหน้าหลังบ้านใช้ render harness + HTTP POST จริงด้วย session ชั่วคราวที่สร้างและลบทิ้งแล้ว
- สลิปโอนเงิน 5 ไฟล์ที่อ้างในตาราง `payments` ไม่มีอยู่ในดิสก์และไม่มีในชุดสำรองใด ๆ ของวันนี้ (เป็นสภาพก่อนรอบนี้ ไม่ได้เกิดจากการกู้คืน) — แถวข้อมูลการชำระเงินยังอยู่ครบ ควรให้ลูกค้าอัปโหลดใหม่หากต้องตรวจสอบย้อนหลัง
- ชุดสำรองยืนยันหลังกู้คืนข้อมูล: `C:\Users\chok\Backups\GamerShop\20261119-202809` (SHA-256 ใน `MANIFEST.md`, นับแถวครบ 24 ตาราง)
- รูปเพชร/Robux ที่ใส่เป็นภาพตัวอย่างสำหรับทดสอบ แทนที่ด้วยรูปจริงได้ที่หน้าแก้ไขสินค้า
- งานค้างเดิมยังอยู่: สินค้า id 4 (`instagram-followers`) ยังไม่มี variant; ไฟล์ `PHPSESSID=qodershopverify1` รอยืนยันลบ; ข้อความติดต่อ/ชำระเงินยังเป็นตัวอย่าง

## 15. รอบปรับปรุง 2026-11-19 (Milestone 9 — คูปอง + ประวัติ/สิทธิ์ + Responsive + สีพื้นหลัง)

**15.1 ระบบคูปองส่วนลด (`includes/coupons.php`, `admin/coupons.php`)**

- เมนูหลังบ้าน "คูปองส่วนลด" (top-level) + ตาราง `coupons`, `coupon_products`, `coupon_categories`, `coupon_redemptions`; คอลัมน์ออเดอร์ `coupon_id`, `coupon_code`, `coupon_discount`
- สร้างโค้ดกำหนดเอง (ตัวเล็ก/ใหญ่ได้), ชื่อ/รายละเอียด, เปอร์เซ็นต์หรือจำนวนเงิน, ส่วนลดสูงสุด, ยอดขั้นต่ำ, ขอบเขต all/products/categories, ใช้ร่วมส่วนลดอื่น, เปิด/ปิด, วันเริ่ม/หมดอายุ
- จำกัดจำนวนใช้ทั้งหมด + ต่อเบอร์ลูกค้า; แสดงใช้ไป/เหลือ; ครบแล้วหยุดอัตโนมัติ; ตรวจซ้ำฝั่งเซิร์ฟเวอร์และล็อกแถว `SELECT ... FOR UPDATE` ตอน checkout กันการใช้เกินพร้อมกัน
- สถานะ: กำลังใช้งาน / หมดอายุ / ครบจำนวนการใช้ / ปิดใช้งาน / ยังไม่เริ่ม; ค้นหารหัสหรือชื่อ, แก้ไข, เปิด-ปิด, ลบ, รีเซ็ตจำนวนใช้ (สิทธิ์แยก + log before/after)

**15.2 ตะกร้า/ออเดอร์ + ประวัติ**

- `cart.php` ใช้/นำคูปองออกได้; `checkout.php` ตรวจซ้ำแบบ lock แล้วบันทึก snapshot ลง `coupon_redemptions` (โค้ด/ชื่อ/ส่วนลด/ชื่อ-เบอร์/ยอดก่อน-หลัง/สถานะ) และเพิ่ม `used_count`
- ยกเลิกออเดอร์ → คืนจำนวนใช้ + ประวัติเป็น `cancelled` + `released_at`; เปิดออเดอร์อีกครั้ง → กันจำนวนซ้ำ/reactivate; ลบออเดอร์ → คูปองไม่รั่ว
- `track.php` และหน้าหลังบ้านแสดงคูปอง/ส่วนลด; `order_view.php` แก้ให้คืนสิทธิ์คูปองก่อนลบออเดอร์
- ลบคูปองไม่ทำลายประวัติ: FK `coupon_redemptions.coupon_id` เป็น `ON DELETE SET NULL` และออเดอร์ที่ถูกลบตั้ง `order_id NULL` (migration `migrate-coupon-history.sql`)

**15.3 สิทธิ์ประวัติคูปอง (`admin/coupon_history.php`)**

- หน้าแยก 2 แท็บ: ประวัติการใช้ (รหัส, ชื่อ+%, ลูกค้า, เลขออเดอร์, ยอดก่อน/ส่วนลด/ชำระ, วันเวลา, สถานะ) และประวัติจัดการ (ใคร/เมื่อไร/ก่อน-หลัง)
- สิทธิ์ระดับ action: `view`, `view_usage`, `view_totals`, `view_order`, `view_customer`, `view_logs`, `export`; ตรวจด้วย `require_perm()` ฝั่งเซิร์ฟเวอร์ทุกครั้ง (ไม่ใช่ซ่อนเมนู), ข้อมูลลูกค้าปิดบังเมื่อไม่มีสิทธิ์, export CSV ต้องมีสิทธิ์
- OWNER เข้าได้ทั้งหมด; SUPPORT/MANAGER ค่าเริ่มต้นไม่มีสิทธิ์; แอดมินที่กำหนดสิทธิ์เองเห็นเฉพาะที่ให้; การเปลี่ยนแปลงสิทธิ์ถูกบันทึกใน Activity Log ตามเดิม; ทีมงานทั่วไปแก้/ลบประวัติไม่ได้

**15.4 Responsive + สีพื้นหลัง**

- Header เดสก์ท็อปสองแถว (โลโก้/ตะกร้า/ค้นหา แถวบน, เมนูแถวล่าง) ไม่บีบ/ไม่ทับ; ตรวจ 1440/1280/1024/900/880/861px ไม่มี overflow
- Drawer มือถือ: ปุ่มปิด, พื้นหลังมืด, ปิดด้วย Esc/คลิกนอก/เลือกเมนู, accordion หมวดหมู่เลื่อนได้, ปุ่มสูง ≥48px; ตะกร้า/ค้นหาบนมือถือจัดใหม่; ตารางหลังบ้านมี `min-width` เลื่อนแนวนอนแทนการบีบ (admin.css v=6)
- ตั้งค่าสีพื้นหลังใน `admin/settings.php`: color picker + HEX + พรีวิว + ปุ่มค่าเริ่มต้น, ตรวจ HEX ฝั่งเซิร์ฟเวอร์, `--bg` มีผลทั้งเดสก์ท็อป/มือถือ, ตรวจความสว่างแล้วสลับ `body.bg-dark` ให้ตัวอักษร/การ์ดอ่านง่าย

**ผลทดสอบ**

- Coupon engine (CLI): **23/23 PASS** (percent/cap/min/fixed/exhausted/scheduled/expired/inactive/scope/lock/record/release/reactivate/rollback)
- Admin HTTP จริง: **33/33 PASS** (สร้าง/ซ้ำถูกปฏิเสธ/แก้ไข+toggle/รีเซ็ต/log before-after/ประวัติ/เมทริกซ์สิทธิ์/ไม่มี session ถูกกัน)
- E2E หน้าร้านจริง: **41/41 PASS** (เพิ่มตะกร้า → ใช้โค้ดตัวเล็ก → ลด 15% = ฿1.65 → ยอด ฿9.35 → นำออก → ใช้ซ้ำ → checkout → คูปองในออเดอร์/ประวัติ/used_count → track → ยกเลิกคืนสิทธิ์ → เปิดใหม่ → ลบออเดอร์/คูปองแล้วประวัติยังอยู่)
- PHP lint ไฟล์ที่แก้ทั้งหมดผ่าน; ภาพยืนยัน: `shot-admin-coupons-mobile.png`, `shot-admin-coupon-history-mobile.png`, `shot-admin-bg-color-mobile.png`, `shot-admin-bg-dark-preview-mobile.png`, `shot-cart-coupon-desktop.png`, `shot-cart-coupon-mobile.png`, `shot-cart-coupon-mobile-summary.png`

**ข้อมูลทดสอบ/สำรอง**

- ลบคูปองตัวอย่าง WELCOME10 และแถวประวัติที่เป็นข้อมูลทดสอบออกแล้ว (`coupons` = 0, `coupon_redemptions` = 0); จำนวนออเดอร์จริงไม่หาย (34 รายการ รวมออเดอร์จริงที่เข้ามาระหว่างทดสอบ)
- ไม่มีการรีเซ็ตรหัสแอดมินหรือแตะ session ของเจ้าของ (`qodershopverify1`); session ที่สร้างเพื่อทดสอบถูกลบหลังตรวจ
- ชุดสำรองยืนยันหลังรอบนี้: `C:\Users\chok\Backups\GamerShop\20261119-213558` — dump 269,155 bytes, ทดสอบ import เข้า temp DB แล้วนับแถวตรงทุกตาราง (mismatch=0), ไฟล์เว็บ 113 ไฟล์, SHA-256 อยู่ใน `MANIFEST.md`; ชุดก่อนเปลี่ยนแปลง: `20261119-212135`


## 16. รอบปรับปรุง 2026-11-19 (Milestone 10 — ช่องกรอกโค้ดสินค้า + ยืนยันการชำระเงินพร้อมสลิป)

**16.1 สคีมา (`setup.php` + ปรับ DB จริง)**

- `products` เพิ่ม `code_enabled TINYINT(1) DEFAULT 0`, `code_label VARCHAR(150)`, `code_help VARCHAR(255)`, `code_placeholder VARCHAR(180)`
- `order_items` เพิ่ม `code_label VARCHAR(150)`, `code_value VARCHAR(255)`, `code_confirmed_at DATETIME` — เก็บโค้ดผูกกับบรรทัดสินค้า/ออเดอร์ที่ถูกต้อง
- ตรวจคอลัมน์ใน DB จริงและใน dump ที่ restore แล้วครบทั้ง 7 คอลัมน์

**16.2 ตั้งค่าช่องโค้ดต่อสินค้า (`admin/product_edit.php`)**

- ส่วน "ช่องกรอกโค้ดสำหรับลูกค้า": เปิด/ปิดแยกสินค้า, กำหนด Label, Help, Placeholder; ใช้ได้กับทุกชนิดราคา (ราคาคงที่/แพ็กเกจ/ตัวเลือก)
- ค่าเริ่มต้น label = "โค้ดสำหรับให้บริการ"; เปิดช่องแล้วหน้าร้านแสดงช่องกรอกอัตโนมัติในขั้นสั่งซื้อ; ปิดแล้วซ่อนทั้งหน้าร้าน/ตะกร้า

**16.3 ลูกค้ากรอก/ยืนยันโค้ด (`code_confirm.php`, `product.php`, `cart.php`, `checkout.php`, `order.php`)**

- ยืนยันโค้ดได้ครั้งเดียวต่อรายการ (scope `direct:<product>` และ `cart:<key>`); หลังยืนยันแสดงข้อความ **"คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว"** และล็อกโค้ด
- ยืนยันซ้ำด้วยค่าเดิม = สำเร็จซ้ำได้ (idempotent); ค่าใหม่ถูกปฏิเสธพร้อมแจ้งล็อก; เปลี่ยนตัวเลือก/ลบรายการต้องยืนยันใหม่
- สั่งซื้อ/checkout ไม่ได้ถ้ายังไม่ยืนยันโค้ดของทุกรายการที่เปิดช่อง; บันทึก `code_label/code_value/code_confirmed_at` ลง `order_items`
- กันส่งซ้ำด้วย `checkout_token` ใช้ครั้งเดียว (ทั้งหน้าสินค้าและตะกร้า) — กดส่งซ้ำ/เปิดสองแท็บไม่ได้ออเดอร์ที่สอง
- แสดงโค้ดในหน้าขอบคุณ, `track.php`, และหลังบ้าน (คอลัมน์ "โค้ดที่ลูกค้ากรอก" + เวลายืนยัน)

**16.4 ยืนยันการชำระเงิน + แนบสลิป (`thanks.php`, `includes/functions.php::review_payment()`)**

- หน้าคำสั่งซื้อมีสรุปยอดที่ต้องชำระ + สถานะ + ช่องแนบสลิป (บังคับ) + ปุ่ม **"ยืนยันการชำระเงิน"**; ฝั่งเซิร์ฟเวอร์ตรวจว่ามีไฟล์จริงก่อนบันทึก (ไม่มีสลิป = บล็อก)
- สำเร็จแล้วแสดง **"ส่งหลักฐานการชำระเงินเรียบร้อยแล้ว กรุณารอทีมงานตรวจสอบ"**; บันทึก `payments` สถานะ `pending`, ออเดอร์เป็น `pending` (ไม่ใช่ชำระแล้ว) และ `awaiting_payment`
- ล็อกแถว `orders` + `payments` ด้วย `FOR UPDATE`: กดยืนยันซ้ำ/พร้อมกันไม่ได้สลิปซ้ำ; ถ้าถูกปฏิเสธแล้วแนบใหม่ได้ (ประวัติเดิมคงอยู่)
- สถานะที่ลูกค้าเห็น: รอชำระเงิน → รอตรวจสอบการชำระเงิน → ชำระเงินแล้ว (ตรวจสอบแล้ว) / การชำระเงินไม่ผ่าน (แสดงเหตุผล) / ยกเลิก
- ระบบ **ไม่** เปลี่ยนเป็นชำระแล้วอัตโนมัติหลังแนบสลิป — ต้องให้ทีมงานตรวจสอบก่อนเท่านั้น

**16.5 คิวตรวจสลิปหลังบ้าน (`admin/payments.php`, `admin/order_view.php`, `admin/orders.php`)**

- เมนูใหม่ "คิวตรวจสลิป" แยกหลักฐานรอตรวจสอบออกจากรายการที่ตรวจแล้วชัดเจน; การ์ดแสดงรูปสลิป (เปิดเต็ม), ยอดที่ต้องชำระ/ยอดในสลิป, วันที่-เวลาส่ง, ชื่อ/เบอร์ลูกค้า, ลิงก์เปิดออเดอร์
- ยืนยัน/ปฏิเสธผ่าน `review_payment()` ร่วมกันทั้งสองหน้า: ปฏิเสธต้องระบุเหตุผล, บันทึกผู้ตรวจ (`verified_by`) และเวลา (`verified_at`), กันตรวจซ้ำ, เขียน `order_logs` + Activity Log
- แถบสรุปคิวใน `admin/orders.php` (รอตรวจ/ตรวจแล้ว/ไม่ผ่าน/ยังไม่ชำระ) + ปุ่มยืนยัน/ปฏิเสธในหน้าเปิดออเดอร์
- แก้บั๊กตัวแปรชนกัน: `admin/_layout_top.php` เดิมใช้ `$items` ในลูปเมนู ทำให้ตาราง "รายการสั่งซื้อ" และหน้า "เมนูเว็บไซต์" แสดงผลว่าง (undefined key) — เปลี่ยนเป็น `$menuItems` และตรวจทั้งสองหน้าแสดงครบแล้ว

**ผลทดสอบ (HTTP จริง + DB จริง)**

- ตั้งค่าสินค้า/เปิด-ปิดช่องโค้ด: **12/12 PASS** (สร้างสินค้า 2 แบบ, เก็บค่า DB, หน้าหลังบ้าน, ปิดแล้วหน้าร้านซ่อน, เปิดใหม่แล้วแสดง, สินค้าที่ไม่เปิดไม่แสดง)
- E2E โค้ด + ชำระเงิน: **77/77 PASS** ครอบคลุม
  - โค้ด: สั่งซื้อไม่ได้ถ้ายังไม่ยืนยัน → ยืนยันสำเร็จ + ข้อความตรง → เปลี่ยนค่าไม่ได้ (ล็อก) → ยืนยันซ้ำค่าเดิมผ่าน → บันทึกโค้ดถูกออเดอร์ → ส่งซ้ำด้วย token เดิมไม่ได้
  - ชำระเงิน: ไม่แนบสลิปกดยืนยันไม่ได้ → แนบสลิปสำเร็จ + ข้อความตรง → ออเดอร์เป็น pending (ไม่เป็น paid) → ซ้ำไม่เกิดข้อมูลซ้ำ → เข้าคิวหลังบ้าน → แอดมินยืนยัน → paid + ผู้ตรวจ/เวลา → ตรวจซ้ำถูกปฏิเสธ
  - ปฏิเสธ: ไม่ใส่เหตุผลไม่ได้ → ใส่เหตุผลแล้วสถานะไม่ผ่าน + ลูกค้าเห็นเหตุผล + แนบใหม่ได้ → ยืนยันสลิปใหม่ → paid
  - ตะกร้า: ต้องยืนยันโค้ดก่อน checkout, โค้ดติดรายการที่ถูก, สินค้าที่ไม่เปิดช่องไม่มีโค้ด, checkout ซ้ำไม่ได้, ตะกร้าถูกล้างหลังสำเร็จ
- PHP lint ไฟล์ที่แก้ทั้งหมดผ่าน; ภาพยืนยัน: `evidence/prod_code_config.png`, `storefront_code_confirmed.png`, `cart_code_confirmed.png`, `thanks_pending_slip.png`, `thanks_verified.png`, `admin_payments_queue.png`, `admin_order_code.png`

**ข้อมูลทดสอบ/สำรอง**

- ลบข้อมูลทดสอบครบ: ออเดอร์ทดสอบ 3 รายการ (พร้อม items/payments/logs/form values), สินค้าทดสอบ `ZZTEST*` 2 รายการ, ไฟล์สลิปทดสอบและแถว `media_files`, session ชั่วคราว, สคริปต์ harness/bridge ทั้งหมด; ตรวจแล้ว `products`=17, `media_files`=51, ไฟล์ใน `uploads` ตรงกับชุดสำรองก่อนเปลี่ยน (55 ไฟล์) และหน้าร้านไม่มีสินค้าทดสอบ
- **หมายเหตุจำนวนออเดอร์**: ระหว่างรอบนี้เจ้าของลบ 15 ออเดอร์เองผ่านหน้าหลังบ้านเมื่อ 21:59:50 (มี `delete_order` ใน `admin_activity_logs` ครบ) ทำให้ยอดจริงเหลือ 20 รายการ — ไม่ใช่ข้อมูลสูญหายจากการอัปเดต และไม่มีออเดอร์จริงถูกลบโดยสคริปต์ทดสอบ (ลบเฉพาะเบอร์ทดสอบ 0899990001/0899990002)
- ไม่แตะ session ของเจ้าของ (`qodershopverify1`) และไม่รีเซ็ตรหัสแอดมิน
- ชุดสำรองยืนยันหลังเปลี่ยนแปลง: `C:\Users\chok\Backups\GamerShop\20261119-220931` — dump 274,424 bytes, SHA-256 `d46af383aa5d5dc3d3840f82e6267a992d56a0f3f5009204712d953d5cae37ae`, ไฟล์เว็บ 113 ไฟล์, import เข้า scratch DB แล้วนับแถวตรง 28/28 ตาราง; ชุดก่อนเปลี่ยนแปลง: `20261119-215056`

---

## 17. รอบปรับปรุง 2026-11-19 (Milestone 11): กรอกโค้ดแล้วลดส่วนลดทันที

**ความต้องการ:** "เวลากรอกโค้ดให้มันลดให้เลย" — ช่องกรอกโค้ดบนหน้าสินค้าต้องรับรหัสคูปองของร้าน และแสดงส่วนลด/ยอดชำระใหม่ทันที รวมถึงใช้ส่วนลดจริงตอนสร้างออเดอร์

**17.1 การทำงานใหม่**

- `code_confirm.php` (scope `direct`): เมื่อโค้ดที่กรอกตรงกับคูปอง (`coupon_find_by_code`) จะตรวจกับแพ็กเกจ/ตัวเลือกและจำนวนที่เลือกจริง แล้ว:
  - ผ่าน → ล็อกโค้ดตามเดิม + ผูกคูปองกับสินค้าใน session + flash **"คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว — ใช้คูปอง 1412 ลด ฿100 (เหลือชำระ ฿25)"**
  - ไม่ผ่าน (ขั้นต่ำ/หมดอายุ/ปิดใช้งาน/นอกขอบเขต) → แจ้งเหตุผลของคูปองและ **ไม่ล็อกโค้ด** เพื่อให้แก้ไขได้
  - รหัสที่ไม่ใช่คูปองยังทำงานเป็นโค้ดบริการเหมือนเดิม (ไม่กระทบของเดิม)
- เก็บตัวเลือก/จำนวนที่ใช้ตอนกรอกโค้ดไว้ใน session (`direct_coupons.direct:<id>.sel`) เพื่อให้กลับมาหน้าร้านแล้วเห็นส่วนลดทันที (คงแพ็กเกจ ฿125 และจำนวนเดิม)
- `product.php`: แสดงกล่องเขียว "ใช้คูปอง 1412 — ลด ฿100 (ยอดชำระ ฿25)", แถว "โค้ดส่วนลด (1412) -฿100", ยอดชำระเป็น ฿25, ปุ่ม **"ยกเลิกโค้ด"** (ล้างโค้ด+คูปอง) และ JS คำนวณส่วนลดใหม่ทันทีเมื่อเปลี่ยนแพ็กเกจ/จำนวน (รองรับ fixed/percent/max_discount/min_subtotal และขอบเขตสินค้า/หมวดหมู่)
- `order.php`: ตรวจคูปองซ้ำกับยอดจริง (รวม `per_customer_limit`) ก่อนสร้างออเดอร์; ใน transaction ล็อกแถวคูปอง (`coupon_lock_and_validate`) กันใช้เกินจำนวนพร้อมกัน; เขียน `coupon_id/coupon_code/coupon_discount`, `discount` รวมโปรโมชั่น+คูปอง, ยอด `total` หลังหักคูปอง; บันทึก `coupon_redemptions` + เพิ่ม `used_count` + log; ล้างโค้ด/คูปองหลังสำเร็จ
- `cart.php`: กด Enter ในช่องคูปอง = กดปุ่ม "ใช้คูปอง" (ไม่ส่งฟอร์ม checkout ทั้งฟอร์ม)
- `includes/coupons.php`: เพิ่ม `direct_coupon_store/forget/current/selection` และ `coupon_applies_to_product`

**17.2 ผลทดสอบ (HTTP จริง + DB จริง) — 38/38 PASS**

- คูปอง `1412` (fixed ฿100, ขั้นต่ำ ฿90, จำกัด 1 ครั้ง/เบอร์) กับสินค้า 21 แพ็กเกจ ฿125: กรอกโค้ด → หน้าร้านแสดง ฿25 ทันที, แพ็กเกจ/จำนวนคงอยู่, ข้อความยืนยันตรง
- สร้างออเดอร์จริง: `total=25.00`, `discount=100.00`, `coupon_id=33`, `coupon_code=1412`, `coupon_discount=100.00`; `order_items.code_value=1412`, `line_total=125`; `coupon_redemptions` completed; `used_count` +1; หน้าขอบคุณแสดงคูปอง -฿100 และยอด ฿25
- เงื่อนไขขั้นต่ำ: แพ็กเกจ ฿30 + คูปอง 1412 → ถูกปฏิเสธ "ยอดซื้อขั้นต่ำ ฿90" และไม่ล็อกโค้ด
- ปุ่มยกเลิกโค้ด: ล้างสำเร็จ, ช่องกรอกกลับมา, ไม่มีแถวส่วนลดค้าง
- ไม่กระทบระบบเดิม: โค้ดบริการทั่วไปยังยืนยัน/ล็อก/กันส่งซ้ำได้; PHP lint ผ่านทุกไฟล์; หน้า index/product/cart/track โหลด 200 ไม่มี warning
- ภาพยืนยัน: `evidence/product_coupon_applied.png` (ยอด ฿25 + แถวส่วนลด), `evidence/thanks_coupon_applied.png` (คูปอง 1412 -฿100, QR ฿25)

**17.3 ข้อมูลทดสอบ/สำรอง**

- ลบข้อมูลทดสอบครบ: ออเดอร์ทดสอบ (เบอร์ 0899990003/0004/0005) พร้อม items/redemptions/logs/form values, profiles ทดสอบ, session/cookie/สคริปต์ harness, Chrome profile ชั่วคราว; คูปอง `1412` ของเจ้าของยังอยู่ครบและ `used_count` กลับเป็น 0 (ไม่มีการลบคูปองหรือแก้เงื่อนไข)
- จำนวนออเดอร์คงเดิม 20 รายการ, `coupon_redemptions`=0
- ชุดสำรองก่อนทดสอบรอบนี้: `C:\Users\chok\Backups\GamerShop\20261119-222218` (dump 275.1 KB, row count ตรง 28 ตาราง, ไฟล์เว็บ 114)
- ชุดสำรองยืนยันหลังเปลี่ยนแปลง: `C:\Users\chok\Backups\GamerShop\20261119-222737` — dump 275.1 KB, SHA-256 `9c2714008af8bc56b9666ce68c9f23413f9eac4751121f9670be5974d89ac830`, ไฟล์เว็บ 114 ไฟล์, import ทดสอบแล้ว row count ตรง 28/28 ตาราง

---

## 18. รอบปรับปรุง 2026-11-20: Redesign UI/UX (อ้างอิง OverTopup + KHANTHEP)

**ความต้องการ:** ปรับหน้าตาร้านทั้งระบบให้ทันสมัย สะอาดตา ระยะห่างพอดี ใช้องค์ประกอบสีเดียวกันทุกหน้า รองรับทุกขนาดจอ โดยนำจุดเด่นด้านข่าวสาร/บทความของ OverTopup ผสมกับความชัดเจนของหน้าร้าน/ระบบเลือกสินค้าของ KHANTHEP — คงเอกลักษณ์ร้านเอง ไม่ลอกทั้งหมด และทุกฟังก์ชันเดิมต้องทำงานเหมือนเดิม

**18.1 ไฟล์ที่แก้ (ใช้งานจริงแล้ว ไม่มีไฟล์ staging ค้าง)**

- `assets/style.css` — แก้ระบบหลัก:
  - `html, body { overflow-x: clip }` แทน `hidden` (แก้คอลัมน์รูปหน้าสินค้า sticky ไม่ติด เพราะ `hidden` ทำให้ body กลายเป็น scroll container ผิดพฤติกรรม) — คงการกันล้นแนวนอนไว้
  - `.gallery-main img` เป็น `object-fit: contain` (รูปไม่ถูกครอป)
  - `.option-grid` เป็น auto-fill `minmax(136px, 1fr)` + `align-items: start` (การ์ดแพ็กเกจไม่ยืดสูงเกิน)
  - เพิ่ม `.sec-heading` ให้หัวข้อ section (เช่น "ขั้นตอนการสั่งซื้อ") อยู่นอกการ์ด ไม่เหลือการ์ดว่าง
  - มือถือ: ตะกร้า `.qty-row` เป็น grid 3 คอลัมน์ (ช่องจำนวน+ปุ่มอัปเดต+ปุ่มลบ ไม่ทับกัน); hero แสดงรูปศิลป์ (`.hero-art`) แทนการซ่อน แต่ซ่อน `.hero-float`
- `includes/header.php` — bump `style.css?v=13` (กันแคช CSS เก่า)
- `includes/sections.php` — case `heading` ใช้ `.sec-heading`
- `product.php` — จัดเรียงแพ็กเกจ/ตัวเลือกที่ "มีรูป" ขึ้นก่อน (usort) โดยคงค่าเริ่มต้นที่เลือกไว้ตาม id เดิม → การ์ดมีรูปเต็มแถวบน การ์ดข้อความไม่ถูกยืด
- `cart.php` — ลบบล็อก `<style>` เก่าในไฟล์ (สี hardcode ทับ CSS กลาง) และใช้ `.field-grid` จัดฟอร์มลูกค้า (ชื่อ/เบอร์/อีเมล/หมายเหตุ span-2); ย่อ placeholder ช่องคูปอง

**18.2 ผลทดสอบ (HTTP จริง + DB จริง + สกรีนช็อต)**

- Smoke 10 หน้าร้าน: HTTP 200 ทั้งหมด, ไม่มี PHP warning/notice
- ไม่มี horizontal overflow ที่ 390px: index, category, product, news, cart (วัด `scrollWidth` เทียบ viewport)
- Sticky คอลัมน์รูปหน้าสินค้า (เดสก์ท็อป ≥1025px): ติดจริงที่ความสูงคงที่หลังแก้ `overflow-x: clip` (วัด `boundingClientRect` ระหว่างสกรอลล์)
- Flash Sale: ใส่สินค้าทดสอบ fixed-price 3 รายการชั่วคราว → แสดงนับถอยหลัง (71 ชม./59 นาที/53 วินาที) + ราคาขีดฆ่า ถูกต้อง แล้วลบออก (DB กลับเป็น 17 สินค้า)
- ตรวจการ์ดหมวดหมู่: วัด rect ทุกใบ — สูงเท่ากัน (435px), ราคาชิดล่างเท่ากัน, ปุ่มอยู่ระดับเดียวกัน
- E2E สั่งซื้อจริง 2 รอบ: เพิ่มลงตะกร้า → checkout (ฟิลด์ต่อรายการ `f_*` + `checkout_token` ใช้ครั้งเดียว) → orders/order_items ถูกต้อง → ตัดสต็อกจริง → หน้าขอบคุณมี QR + อัปโหลดสลิปได้; แล้วลบออเดอร์/รายการทดสอบและคืนสต็อกครบ (orders=0, order_items=0, stock=11)
- ป้องกัน regress: คงสัญญา JS เดิมครบ (`#buyForm`, `#liveTotal`, `#summaryUnit`, `#summaryQty`, `#unitPriceText`, `#qtyInput`, `#liveCouponRow`, `#liveCouponAmount`, `#mainImage`, radio `package_id`/`variant_id` + `data-price`/`data-image`, `.gallery-thumbs img[data-main]`, `data-add-cart`, `data-skip-validate`)
- ภาษาไทย: ป้อนชื่อลูกค้า UTF-8 ผ่านไฟล์ body (ไม่ผ่าน shell) → เก็บและแสดง "ทดสอบ UI ภาษาไทย" ถูกต้อง (ยืนยันว่าไม่ใช่บั๊กแอป)
- ภาพยืนยัน: `evidence/ui-home-desktop-final.png`, `ui-home-mobile-final.png`, `ui-home-mobile-final2.png`, `ui-home-flash.png`, `ui-category-desktop.png`, `ui-product-desktop*.png`, `ui-product-mobile*.png`, `ui-product-variant.png`, `ui-cart-desktop.png`, `ui-cart-mobile.png`, `ui-nav-drawer.png`, `ui-nav-drawer-open.png`, `ui-search-desktop.png`, `ui-search-mobile.png`, `ui-thanks-desktop.png`

**18.3 ข้อมูลทดสอบ/สำรอง**

- ไม่มีข้อมูลจริงสูญหาย: สินค้าคง 17, ออเดอร์ 0 (ก่อนรอบนี้ก็ 0), สต็อกคืนครบ 11, `media_files` ไม่เปลี่ยน
- ไม่แตะ session เจ้าของ (`qodershopverify1`) และไม่รีเซ็ตรหัสแอดมิน
- ชุดสำรองยืนยันหลังเปลี่ยนแปลง: `C:\Users\chok\Backups\GamerShop\20261120-073706` — "DB rows verified", ไฟล์เว็บ 119 ไฟล์

**18.4 แก้บั๊กเมนูมือถือ (2026-11-20): กด "เพิ่มเติม" แล้วแผงเมนูไปโผล่ข้างนอก**

- อาการ: ในเมนูมือถือ (☰) กด "เพิ่มเติม" แล้วแผงลิงก์เลื่อนออกไปทางซ้ายนอก drawer (วัดได้ left=-62px, transform `translateX(-146px)`) ลิงก์ถูกตัดหาย ดูเหมือนกล่องว่างลอยอยู่ข้างเมนู
- สาเหตุ: กฎเดสก์ท็อป `.nav-drop:focus-within .drop-panel { transform: translate(-50%, 0) }` มี specificity สูงกว่ากฎมือถือ `.nav-more .drop-panel { transform: none }` — ปุ่มถูกโฟกัสหลังแตะ จึงเลื่อนแผงไป -50% ของความกว้าง
- แก้: เพิ่มกฎใน `@media (max-width: 1024px)` ที่ specificity เท่ากันและอยู่หลังกว่า — `.nav-drop:hover/.nav-more:hover/.nav-drop:focus-within/.nav-more:focus-within .drop-panel { transform: none }` (ครอบทั้ง "หมวดหมู่" และ "เพิ่มเติม")
- ปรับต่อ: caret หมุน 180° เมื่อเปิด (`.caret` มี transition), เปิดเมนูหนึ่งแล้วปิดอีกเมนูอัตโนมัติ (accordion) ในสคริปต์ท้าย `includes/footer.php`; bump `style.css?v=14`
- ผลทดสอบ (วัด rect จริง + สกรีนช็อต): 390px — แผง "เพิ่มเติม" อยู่ 84–376 ในการ์ด drawer 70–390, 5 ลิงก์แสดงครบ; "หมวดหมู่" 84–376 เช่นกัน; 320px — 58.8–306 (ไม่ล้น, scrollWidth=320); หน้า news.php ผลเดียวกัน; accordion ทำงาน (เปิด "หมวดหมู่" แล้วเปิด "เพิ่มเติม" → หมวดหมู่ปิด), แตะซ้ำปิดแผง (display:none); เดสก์ท็อป 1440px hover/focus ยังจัดกลางใต้ปุ่มเหมือนเดิม
- PHP lint ผ่าน, smoke 10 หน้า = 200 ทั้งหมด
- ภาพยืนยัน: `evidence/ui-nav-more-fixed.png`, `ui-nav-cat-fixed.png`, `ui-nav-more-320.png`, `ui-nav-more-desktop.png`
- ชุดสำรองยืนยันหลังแก้: `C:\Users\chok\Backups\GamerShop\20261120-075457` — dump 289.7 KB, restore test PASSED (30 ตาราง row count ตรง), ไฟล์เว็บ 119 ไฟล์ (DB ไม่มีการเปลี่ยนแปลงข้อมูล)

## 19. รอบปรับปรุง 2026-11-20: Micro-interactions / Interactive Animation

**ความต้องการ:** เพิ่มเอฟเฟกต์การโต้ตอบให้ทั้งหน้าร้านและหลังบ้าน 7 ข้อ — (1) เปลี่ยนหน้าฟุ้ง (2) คลิก/แตะมีการตอบสนอง (3) แอนิเมชันสำเร็จ (4) อนิเมชันโหลด (5) แจ้งเตือน (6) โฟกัสช่องกรอก (7) ตั้งค่าเปิด/ปิดเอฟเฟกต์ (เบา / ปกติ / ปิดทั้งหมด) — **ห้ามเปลี่ยนตำแหน่งเมนู การ์ด ปุ่ม หรือ layout เดิม, ห้ามกระทบระบบซื้อขาย/หลังบ้าน, ต้องไม่เล่นถี่จนรบกวน, รองรับมือถือ+คอมพิวเตอร์+Reduce Motion, และห้ามโชว์เอฟเฟกต์สำเร็จถ้าระบบยังไม่บันทึกจริง** เจ้าของให้ความสำคัญข้อ 2, 3, 5, 7 มากที่สุด

**19.1 ไฟล์ใหม่/ไฟล์ที่แก้ (ใช้งานจริงแล้ว)**

- `assets/fx.css` (ใหม่) — รวมทุกเอฟเฟกต์แบบ CSS-only ไม่แตะ layout: page fade-in/out, ripple (`currentColor`, จางหายเอง), `:active` scale .965, `.fx-pop` ตอนเลือกแพ็กเกจ/checkbox, shimmer รูปที่ยังโหลดไม่เสร็จ, focus glow 4px `rgba(59,130,246,.16)` + ขอบ `#60a5fa`, bell shake + badge + notice dropdown, toast ลอยล่างกลางจอ, sparkles สำเร็จ
- `assets/fx.js` (ใหม่) — IIFE, ออกทันทีถ้า body ไม่ใช่ `fx-normal`/`fx-light` หรือผู้ใช้ตั้ง Reduce Motion; เปิด API `window.FX = { toast, success, sparkle }`; จัดการ: แตะลิงก์/ส่งฟอร์ม → fade out สั้น (70/110ms) + แถบโหลดบนสุด, ripple บนปุ่ม/การ์ดตัวเลือก, `.fx-pop` เมื่อเปลี่ยน radio/checkbox, ใส่ไอคอน ✓/!/i + sparkles ให้ `.flash`/`.alert` สำเร็จ, shimmer รูปที่ยังโหลดไม่เสร็จ, เปิด/ปิดกระดิ่งแจ้งเตือน (คลิกนอก/Escape ปิด)
- `includes/functions.php` — `fx_level()` (อ่าน setting, ค่าไม่ถูกต้องถือเป็น `normal`) และ `fx_body_class()` (คืน `fx-*` + `bg-dark` เดิม)
- `includes/header.php` — โหลด `fx.css?v=1`, `<body class="fx-normal">` (หรือ `fx-light`/`fx-off`)
- `includes/footer.php` — โหลด `fx.js?v=1`; accordion ของ dropdown มือถือ (เปิดอันหนึ่งปิดอีกอัน)
- `article.php`, `admin/_layout_bottom.php` — ปุ่ม "คัดลอกลิงก์/คัดลอก" ใช้ `FX.toast` และแก้บั๊กเดิมที่กดคัดลอกไม่สำเร็จแล้วขึ้นว่าสำเร็จ (fallback `execCommand` จริงจัง)
- `admin/_layout_top.php` — กระดิ่งแจ้งเตือน (เฉพาะคนมีสิทธิ์ orders) นับสลิปรอตรวจด้วย `SELECT COUNT(*) ... status='pending'` ครอบ try/catch; badge แสดงเฉพาะเมื่อ >0; โหลด fx.css/fx.js
- `admin/settings.php` — แท็บ "เอฟเฟกต์" + การ์ดตั้งค่า (radio chips: ปิดทั้งหมด / เบา / ปกติ) บันทึกผ่าน action `save_fx` พร้อม `require_perm('settings','edit')` + activity log

**19.2 ข้อ 7 — ระดับเอฟเฟกต์**

- `website_settings.fx_level` = `normal` (ค่าเริ่มต้น) / `light` (เร็วขึ้น: fade-in .22s, fade-out .1s, ripple จางลง) / `off` (ไม่มี CSS animation, JS ไม่ทำงาน, `window.FX` ไม่ถูกสร้าง)
- ค่าไม่ถูกต้องที่ส่งมา → บันทึกเป็น `normal` (กันข้อมูลเพี้ยน)
- ทดสอบบันทึกจริง: off → light → normal เปลี่ยนใน DB และ body class เปลี่ยนทันทีทุกครั้ง (ไม่ต้องล้างแคช), ลบแถว activity log ของการทดสอบออกแล้วเพื่อให้ log จริงสะอาด

**19.3 การรับประกันตามข้อกำหนด**

- ไม่มีการเปลี่ยนตำแหน่ง/ขนาดองค์ประกอบ: เอฟเฟกต์เป็น animation/opacity/shadow บนองค์ประกอบเดิมเท่านั้น (วัด rect ก่อน/หลังแล้วเท่าเดิม)
- Reduce Motion: `@media (prefers-reduced-motion: reduce)` ปิด animation ทั้งหมด + JS ออกก่อนสร้าง FX
- เอฟเฟกต์สำเร็จผูกกับ flash ที่เซิร์ฟเวอร์ส่งมาจริงเท่านั้น (บันทึก DB สำเร็จ → redirect → flash → ✓ + sparkles) ไม่มี optimistic success ฝั่ง JS
- เอฟเฟกต์ไม่เล่นวนซ้ำ: กระพริบกระดิ่งแค่ 2 รอบเมื่อมีรายการใหม่, ripple/toast ครั้งต่อการกระทำ, shimmer เฉพาะรูปที่ยังโหลดไม่เสร็จ

**19.4 ผลทดสอบ (วัดค่าจริง + HTTP/DB จริง + สกรีนช็อต)**

- โหมด normal: body `fx-normal`; flash สำเร็จมีไอคอน ✓ + sparkles 8–12 จุด; ripple เกิดจริงบน pointerdown; focus glow วัดได้ `rgba(59,130,246,0.16) 0 0 0 4px` + ขอบ `rgb(96,165,250)`; เลือกแพ็กเกจ → `.fx-pop` + ราคารวมอัปเดต ฿20
- โหมด light: `--fx-in .22s`, `--fx-out .1s`, ripple opacity .15 / .42s, ไอคอน ✓ แสดง
- โหมด off: ไม่มี animation, `window.FX` เป็น undefined, ไม่มีไอคอน/sparkles/focus glow
- Reduce Motion (จำลอง media): animation ทั้งหมดเป็น `none`, FX ไม่ถูกสร้าง
- E2E จริง: กด "เพิ่มลงตะกร้า" บนหน้า product (ฟอร์มจริง + CSRF) → ไปหน้า cart พร้อม flash "เพิ่มลงตะกร้าแล้ว" + ✓ + sparkles + badge ตะกร้า 1 (เดสก์ท็อปและ 390px)
- เปลี่ยนหน้าฟุ้ง: คลิกเมนู "ข่าวสาร" → หน้า news.php โหลดสมบูรณ์ (fade out/in ไม่ค้าง, ไม่บล็อกการนำทาง), `pageshow` คืนสถานะเมื่อกด back
- มือถือ 390px: drawer เปิดได้, แผง "เพิ่มเติม" อยู่ 84–376 (scrollWidth=390 ไม่ล้น) — เอฟเฟกต์ไม่กระทบเมนูที่เพิ่งแก้; flash สำเร็จ + sparkles แสดงถูกตำแหน่ง
- หลังบ้าน: กระดิ่งเดสก์ท็อปแสดง (position [1211,14]) และแผงแจ้งเตือน 983–1247; มือถือ 390px กระดิ่งแสดง (display flex), แผง 29–293 อยู่ในจอ, หัวเรื่อง 62–249 ไม่ถูกบีบ, scrollWidth=390; ปัจจุบันสลิปรอตรวจ = 0 → badge ซ่อน และแผงขึ้น "ไม่มีการแจ้งเตือนใหม่" (ถูกต้อง)
- PHP lint ผ่าน 7 ไฟล์ (functions/header/footer/article/_layout_top/_layout_bottom/settings), smoke: หน้าร้าน index, news, article, product, cart, track, index?q=, category?slug=, assets fx.css/fx.js = 200 ทั้งหมด (checkout = 302 เมื่อตะกร้าว่าง ตามดีไซน์), หลังบ้าน index/settings/orders/payments/news = 200 ทั้งหมด (session ทดสอบชั่วคราวแล้วลบทิ้ง)
- ภาพยืนยัน: `evidence/ui-fx-flash-success.png`, `ui-fx-flash-spark.png`, `ui-fx-focus-glow.png`, `ui-fx-product-select.png`, `ui-fx-addtocart-cart.png`, `ui-fx-nav-fade.png`, `ui-fx-admin-bell.png`, `ui-fx-admin-settings.png`, `ui-fx-off-mode.png`, `ui-fx-light-mode.png`, `ui-fx-reduced.png`, `ui-fx-mobile-menu.png`, `ui-fx-admin-mobile-bell.png`, `ui-fx-mobile-success.png`

**19.5 ข้อมูลจริง/สำรอง**

- ไม่มีข้อมูลจริงสูญหาย: สินค้า 17, สลิปรอตรวจ 0 (ไม่มีรายการค้าง), `fx_level` = normal; ไม่แตะ session เจ้าของ (`qodershopverify1`) ไม่รีเซ็ตรหัสแอดมิน
- ลบไฟล์ทดสอบชั่วคราวครบ: `_fx_admin_preview.html`, `fx-admin-preview.php`, `fx-flash-session.php`, `fx-save-test.php`, `sess_fxvis*`, `evidence/tmp-*.png`
- ชุดสำรองยืนยันหลังเปลี่ยน: `C:\Users\chok\Backups\GamerShop\20261120-082517` — dump 290.1 KB, restore test PASSED (30 ตาราง row count ตรง), ไฟล์เว็บ 121 ไฟล์

## 20. รอบปรับปรุง 2026-11-20: ช่องกรอกโค้ดไม่บังคับ — สั่งซื้อได้เลยโดยไม่ต้องยืนยันโค้ด

**ความต้องการ:** ลูกค้าไม่ต้องกรอก/ยืนยันโค้ดทุกครั้งก่อนสั่งซื้อ กดสั่งซื้อได้เลย เพราะบางคนไม่มีโค้ดสำหรับซื้อหรือลดราคา — แต่ถ้ามีโค้ดก็ยังกรอกเพื่อรับส่วนลดได้เหมือนเดิม

**20.1 สาเหตุ & จุดที่แก้**

- อาการจริง (reproduce ก่อนแก้): เพิ่ม Punishing:Gray Raven ลงตะกร้า → กด "สั่งซื้อ & ชำระเงิน" โดยไม่กรอกโค้ด → ระบบเด้งกลับพร้อม flash "Punishing:Gray Raven: กรุณากรอกและยืนยันช่องกรอกโค้ดสำหรับลูกค้าก่อนสั่งซื้อ" (ไม่มีออเดอร์เกิดขึ้น)
- `checkout.php` — ลบเงื่อนไขบังคับยืนยันโค้ดรายบรรทัด; เปลี่ยนเป็นเก็บ `$confirmedCodes[$key]` เฉพาะรายการที่ลูกค้ายืนยันโค้ดเอง (เพื่อบันทึกลง order_items/ใช้ส่วนลด)
- `order.php` (ซื้อตรงจากหน้าสินค้า) — ลบเงื่อนไขบังคับเช่นกัน; ยังอ่านโค้ดที่ยืนยันแล้วมาเก็บเหมือนเดิม
- `product.php` — ช่องโค้ดขึ้น "(ไม่บังคับ)" แทนเครื่องหมาย * และข้อความช่วยเหลือ: "ไม่บังคับ: มีโค้ดก็กรอกแล้วกดยืนยันเพื่อรับส่วนลด — ไม่มีโค้ดสามารถกดสั่งซื้อได้เลย"
- `cart.php` — หัวช่องโค้ดขึ้น "(ไม่บังคับ)" เมื่อยังไม่ยืนยัน และข้อความ: "ไม่บังคับ: มีโค้ดกรอกเพื่อรับส่วนลด — ไม่มีโค้ดก็สั่งซื้อได้เลย"
- `admin/product_edit.php` — คำอธิบายช่องกรอกโค้ดฝั่งหลังบ้านอัปเดตว่าไม่บังคับ
- ไม่แตะ: ระบบยืนยันโค้ด (ล็อกครั้งเดียว), การตรวจรูปแบบโค้ด, คูปอง/ส่วนลด, สคีมา order_items, การแสดงโค้ดในหลังบ้าน — โค้ดที่ยืนยันแล้วยังไหลเข้าออเดอร์ครบเหมือนเดิม

**20.2 ผลทดสอบ (HTTP/DB จริง — สร้างออเดอร์จริงแล้วลบทิ้งครบ)**

- ตะกร้าไม่กรอกโค้ด → 302 ไป thanks.php?no=ORD-20261120-F924, orders.total ฿30, order_items.code_value = NULL ✓
- ซื้อตรงไม่กรอกโค้ด → 302 ไป thanks, ออเดอร์ ฿30, code NULL ✓
- ซื้อตรง + ยืนยันโค้ด `TESTCODE-2026` → โค้ด/เวลา confirmed บันทึกใน order_items ถูกต้อง ✓
- ตะกร้า + ยืนยันโค้ด `TESTCART-1` → โค้ดบันทึกใน order_items ถูกต้อง (ยืนยัน path `$confirmedCodes` ที่แก้) ✓
- หน้าตะกร้าแสดง "ยืนยันแล้ว + โค้ด" เมื่อยืนยัน, "(ไม่บังคับ)" เมื่อยังไม่ยืนยัน ✓
- ลบออเดอร์ทดสอบครบ: orders=0, order_items=0, order_logs=0, payments=0, สต็อกสินค้าไม่เปลี่ยน, คูปอง/redemption เดิมไม่ถูกแตะ
- PHP lint ผ่าน 5 ไฟล์ (checkout/order/product/cart/admin product_edit), smoke 7 หน้า = 200 ทั้งหมด, ไม่มีข้อความ "ต้องยืนยันก่อนสั่งซื้อ" ค้างในโค้ด
- ภาพยืนยัน: `evidence/ui-nocode-product-desktop.png`, `ui-nocode-product-mobile.png`, `ui-nocode-cart.png`, `ui-code-confirmed-cart.png`, `ui-nocode-thanks.png`
- ชุดสำรองก่อนแก้: `C:\Users\chok\Backups\GamerShop\20261120-082829`; หลังแก้: `C:\Users\chok\Backups\GamerShop\20261120-083329` — dump 290.3 KB, restore PASSED (30 ตาราง row count ตรง), ไฟล์เว็บ 121 ไฟล์

## 21. รอบปรับปรุง 2026-11-20: แจ้งเตือนออเดอร์ด้วยเสียง (Order Sound Notification)

**สิ่งที่เพิ่ม**
- แจ้งเตือนอัตโนมัติไม่ต้องรีเฟรช: `admin/api/notify_poll.php` (กันสิทธิ์: 401/403) + `assets/notify.js`
  - ออเดอร์ใหม่ → การ์ด "มีคำสั่งซื้อใหม่เข้ามา" + เลขที่ + เวลาเปิดลิงก์ไปหน้าออเดอร์
  - สลิปใหม่ (payments pending) → การ์ด "มีหลักฐานการชำระเงินใหม่"
  - สถานะออเดอร์เปลี่ยน → การ์ด "ออเดอร์เปลี่ยนสถานะ"
  - poll ทุก 25 วินาที + pollSoon เมื่อกลับมาโฟกัส/แท็บ visible (throttle 4 วิ) — ทำงานแม้อยู่แท็บอื่น
  - กันแจ้งซ้ำด้วย localStorage `gs_seen_order / gs_seen_payment / gs_seen_log` (baseline ครั้งแรกไม่ยิงย้อนหลัง)
- เสียง: builtin `bell / chime / coin` (`assets/sounds/*.wav` สร้างเองด้วย PHP, ไม่ใช้ไลบรารี) + อัปโหลด MP3/WAV/OGG ≤3 MB ผ่าน `save_upload(..., ['audio'])` ตรวจ MIME ด้วย finfo
- ตั้งค่าใน `admin/settings.php` แท็บ "แจ้งเตือน" (`#notify`): เปิด/ปิดรวม, แยกออเดอร์/สลิป/สถานะ, desktop notification, เสียง 2 ชุด + ทดลองฟัง, ระดับเสียง 0–100 (label สด), เล่นซ้ำ 1–3, สถานะสิทธิ์แจ้งเตือน + ปุ่มขออนุญาต
- ต่ออุปกรณ์: ปุ่ม 🔊/🔇 บนการ์ด 🔔 มุมขวาบน จำค่าใน localStorage ของเครื่องนั้น (`gs_muted`) ไม่กระทบเครื่องอื่น
- eslint ไม่มี (โปรเจกต์ไม่มี build); CSS ใหม่ต่อท้าย `assets/fx.css?v=2` รองรับ reduced-motion

**แก้บั๊กที่พบระหว่างทดสอบ**
- `config.php`: BASE_URL จาก `/admin/api/*.php` เคยได้ `/shop/admin/api` ทำให้ URL เสียงผิด → strip `api` เมื่อพ่อแม่เป็น `admin` ก่อน strip `admin` (ตอนนี้ API คืน `http://localhost/shop/uploads/...`, `.../assets/sounds/...` ถูกต้อง)

**ผลทดสอบจริง (headless Chrome + curl + MySQL)**
- ออเดอร์ทดสอบ #58: poll คืนออเดอร์, stub `HTMLMediaElement.play` นับได้ plays=2 ตาม repeat=2, การ์ด 1 ใบข้อความ "🛒 มีคำสั่งซื้อใหม่เข้ามา ORD-20261120-7EF6 • 08:50", โพลถัดไป (since_order=58) ว่าง = dedupe ผ่าน
- สลิปทดสอบ (payments id 27): plays=`chime.wav`, การ์ด "🧾 มีหลักฐานการชำระเงินใหม่ ... สลิปใหม่ 08:52"
- เปลี่ยนสถานะ (order_logs 150): การ์ด "🔔 ออเดอร์เปลี่ยนสถานะ" (ไม่มีเสียง ตามดีไซน์ — เสียงเฉพาะออเดอร์/สลิป)
- ปิดเสียงบนเครื่อง: หลัง reload ด้วย `gs_muted=1` → plays=0 แต่การ์ดยังขึ้น (3 ใบ), ปุ่มเปลี่ยนเป็น "🔊 เปิดเสียงบนเครื่องนี้"; กดสลับ 2 ครั้ง label ถูกต้อง และ localStorage `gs_muted` เป็น `0` หลังเปิด
- ระดับเสียง/เล่นซ้ำ: stub บันทึก `volume=0.55` ตามค่าที่ตั้ง, repeat=2 เล่น 2 ครั้ง; ตั้ง volume=30 บนหน้าตั้งค่า label อัปเดตเป็น 30, ปุ่มทดลองฟังเล่นไฟล์ที่เลือก
- แท็บอื่น/กลับมาโฟกัส: dispatch visibilitychange → เกิด poll 1 ครั้ง (bgPoll=1)
- อัปโหลดผิดประเภท: `fake.mp3` ถูกปฏิเสธพร้อม flash ภาษาไทย; WAV จริงผ่าน (finfo audio/x-wav)
- mobile 390px: การ์ด 3 ใบ + แผง 🔔 แสดงครบ ไม่มี overflow แนวนอนจริง (scrollWidth = innerWidth จาก device emulation)
- API ไม่มี session = 401 `{"ok":false,"error":"auth"}`; ไฟล์เสียง 200; หน้าเว็บ/ล็อกอิน 200; PHP lint ผ่าน 6 ไฟล์

**เก็บกวาด/คืนค่า**
- ลบออเดอร์ทดสอบ #58 ครบ (orders/order_items/order_logs/payments/order_form_values/coupon_redemptions) + ไฟล์เสียงทดสอบ + media_files #86 — **ไม่แตะออเดอร์จริง #57 (ORD-20261120-E916, paid/verified, 5 logs, payments 25/26)**
- คืนค่าเริ่มต้น: enabled/new_order/new_slip/status/desktop=1, sound_new=builtin:bell, sound_slip=builtin:chime, volume=70, repeat=1
- ลบ session ทดสอบ/ไฟล์ชั่วคราวในเวิร์กสเปซ; สำรองหลังจบ: `C:\Users\chok\Backups\GamerShop\20261120-085621` (128 ไฟล์)
- ภาพหลักฐาน: `evidence/ui-notify-admin-desktop.png`, `ui-notify-slip.png`, `ui-notify-status.png`, `ui-notify-mute.png`, `ui-notify-muted-reload.png`, `ui-notify-settings.png`, `ui-notify-mobile.png`, `ui-notify-volume.png`

## 22. รอบปรับปรุง 2026-11-20: เฟส 1 — Hero Slider + ค้นหา/ตัวกรอง + ติดตามออเดอร์

**สิ่งที่เพิ่ม (ใช้โค้ดเดิมเป็นหลัก ไม่สร้างระบบซ้ำ)**
- Hero slider: `index.php` เรนเดอร์ `.hero-slicer` เฉเมื่อ `active_banners('hero')` > 1 ชิ้น (แบนเนอร์เดียวคงเดิม 100%) + `assets/hero-slider.js` (vanilla, ไม่มีไลบรารี): autoplay 6 วิ, ลูกศร/จุด/คีย์บอร์ด/ปัดบนมือถือ, หยุดเมื่อ hover/แท็บซ่อน, ปิดเองเมื่อ fx-off หรือ prefers-reduced-motion
- ค้นหา: แถบตัวกรองในหน้าผลค้นหา — หมวดหมู่ (รวมหมวดลูก), ช่วงราคา, เรียงลำดับ (แนะนำ/ราคา/ใหม่/ขายดี) โดย "ขายดี" นับจาก `order_items` ของออเดอร์ที่ไม่ยกเลิก; จำกัด 60 ผล
- `category.php`: เพิ่มตัวเลือกเรียง "ขายดี" (คำนวณยอดขายจริงจาก order_items)
- `track.php`: ออเดอร์ยกเลิกแสดงเวลา+เหตุผลจาก log ล่าสุด; รายการชำระเงินระบายสีตามสถานะ (verified/rejected/pending) + ลิงก์ดูสลิป

**ผลทดสอบจริง**: สร้างแบนเนอร์/ออเดอร์ทดสอบแล้วลบครบ; สกรีนช็อต `shot-home-desktop.png`, `shot-category-mobile.png`, `shot-product-desktop.png` (เวิร์กสเปซ); ไม่แตะออเดอร์จริง #57

## 23. รอบปรับปรุง 2026-11-20: เฟส 2 — ศูนย์บัญชีลูกค้า + หน้าวิธีใช้งาน

- `account.php` (ใหม่): ลูกค้าเข้าด้วยเลขคำสั่งซื้อ+เบอร์โทร → เก็บ `$_SESSION['cust_phone']`; แสดงตารางออเดอร์ของเบอร์นั้น (LIMIT 50), คูปองที่ใช้ได้ตอนนี้ (เช็ค is_active/ช่วงเวลา/total_limit/per_customer_limit) และประวัติการใช้คูปอง; ออกจากระบบแบบ POST; ปุ่มคัดลอก `[data-copy]`
- หน้า "วิธีใช้งาน": เพิ่ม `website_pages` slug `how-to` (published, show_in_menu) + `site_menu` — ใช้ระบบหน้า/เมนูเดิมของหลังบ้าน เจ้าของแก้เนื้อหาได้เอง
- ทดสอบจริงด้วยออเดอร์ทดสอบ + คูปองทดสอบ แล้วลบครบ; สกรีนช็อต `evidence/ui-account-desktop.png`

## 24. รอบปรับปรุง 2026-11-20: เฟส 3 — รีวิวลูกค้าจริง + ออเดอร์สำเร็จล่าสุด + ศูนย์ช่วยเหลือ

**รีวิว (verified purchase + กลั่นกรองโดยแอดมิน)**
- ตารางใหม่ `product_reviews` (index: product_id, status, order_id) + helper ใน `includes/functions.php`: `review_summary()`, `reviews_approved()`, `mask_customer_name()`, `review_stars()`
- `review_add.php`: รับ POST อย่างเดียว + `csrf_verify()`; ตรวจออเดอร์จาก `orders JOIN order_items` ว่ามีสินค้านี้และสถานะ paid/processing/completed + เบอร์ตรง → `is_verified=1`, สถานะ `pending`; กันรีวิวซ้ำต่อออเดอร์; รูปแนบผ่าน `save_upload(...,'reviews',['image'],3)`
- `product.php`: เซกชัน `#reviews` — คะแนนเฉลี่ย+ดาว, รายการรีวิวที่อนุมัติ (ชื่อซ่อนบางส่วน เช่น ส***, ป้าย "ซื้อจริง", วันที่, เนื้อหา, รูป) + ฟอร์มส่งรีวิว; สถานะว่างเมื่อไม่มีรีวิว
- `admin/reviews.php` (ใหม่, สิทธิ์ `products`): แท็บ รอตรวจ/เผยแพร่/ไม่เผยแพร่ พร้อมนับ, ค้นหา, actions approve/reject/delete (ลบไฟล์รูป+บันทึก log); เพิ่มเมนู "รีวิวสินค้า" ใน `_layout_top.php`

**ออเดอร์สำเร็จล่าสุด + ศูนย์ช่วยเหลือ**
- `index.php`: เซกชัน `#recent-orders` แสดงออเดอร์ `completed` จริงล่าสุด 6 รายการ (ชื่อซ่อนบางส่วน) — **ซ่อนอัตโนมัติเมื่อไม่มีข้อมูล**; เซกชัน `#support` การ์ดทางลัด 4 ใบ (ติดตามคำสั่งซื้อ/วิธีใช้งาน/บัญชีของฉัน/แชทแอดมินดึงค่า LINE+โทรจาก settings)
- `support.php` (ใหม่): ช่องทางติดต่อแบบไดนามิกจาก `website_settings` (LINE/โทร/อีเมล/Facebook), การ์ดทางลัด, FAQ **ดึงเนื้อหาจากหน้า `faq` เดิมที่เจ้าของแก้ไขได้** (fallback เป็น accordion ในตัว), กล่องปัญหาที่พบบ่อย; เพิ่ม `site_menu` "ช่วยเหลือ"

**ผลทดสอบจริง**: ส่งรีวิวผ่านฟอร์มเบราว์เซอร์จริง (curl เพี้ยนไทยจึงไม่ใช้) → สถานะ pending; แอดมิน approve → แสดงหน้าสินค้า (คะแนน 5.0/5, ส***, ซื้อจริง) ตาม `shot-prod-reviews.png`; reject→approve คืนได้ (302 ทั้งคู่) ตาม `shot-admin-reviews-approved.png`; หน้าแรกแสดงการ์ดออเดอร์สำเร็จ+แถบช่วยเหลือ (`shot-index-done.png`); หน้าช่วยเหลือ `shot-support.png`

## 25. รอบปรับปรุง 2026-11-20: เฟส 4 — อนิเมชันตอนเลื่อน + ตัวเลขนับขึ้น + ประสิทธิภาพ

- `assets/fx.js?v=2`: (7) scroll reveal ด้วย IntersectionObserver กับ `.section/.pay-panel/.stat/.card/.done-card/.sup-card` — เพิ่มคลาส `fx-reveal` ทาง JS เท่านั้น (ไม่มี JS = หน้าปกติ) แล้วเติม `is-in` เมื่อเลื่อนถึง; (8) count-up ตัวเลข `[data-countup]` บนแดชบอร์ดหลังบ้าน (ออเดอร์วันนี้/รายได้/รอดำเนินการ/จำนวนสินค้า) ease-out 800ms (fx-light 450ms)
- `admin/index.php`: ใส่ `data-countup`/`data-prefix` ที่ `.s-value` (เนื้อหายังเป็นตัวเลขจริงสำหรับกรณีไม่มี JS)
- `assets/fx.css?v=3`: reveal transition + neon glow (`fxNeon`, `fxNeonSoft`) เฉพาะ `body.fx-normal` และครอบด้วย `prefers-reduced-motion: no-preference`; ปิดทั้งหมดเมื่อ reduce
- ประสิทธิภาพ: หน้าแรก 0.055 วิ/47 KB, หน้าสินค้า 0.168 วิ/51 KB (curl localhost), รูปการ์ด `loading="lazy"`, `product_reviews` มี index ครบ

**ผลทดสอบจริง**: count-up ลงตัวที่ค่าจริง (`2 | ฿1,217,530 | 0 | 17 / 14` ก่อนลบข้อมูลทดสอบ); reveal: 13 เป้าหมายได้ `is-in` + opacity 1 หลังเลื่อน (`shot-reveal.png`); ตั้ง `fx_level=off` ชั่วคราว → `reveal=0`, `animationName=none` แล้วคืนเป็น `normal`; สกรีนช็อตแดชบอร์ด `shot-admin-dash.png`

**เก็บกวาด/สำรอง (จบทุกเฟส)**
- ลบข้อมูลทดสอบทั้งหมด: ออเดอร์ #61 (ORD-20261120-REV1) + order_items #63 + รีวิวทดสอบ #2 + session `sess_gsrev0001` + ไฟล์ชั่วคราวในเวิร์กสเปซ — **ออเดอร์จริง #57 คงเดิม (paid/verified, ฿1,217,500)** และรายได้แดชบอร์ดกลับเป็น 1,217,500 ตรงตาม SQL เดียวกัน
- สำรองก่อนลบ: `C:\Users\chok\Backups\GamerShop\20261120-095051`; สำรองสุดท้ายหลังเก็บกวาด: `20261120-095319` (133 ไฟล์, ตรวจแถว DB ผ่าน)
- smoke test หลังจบ: 200 ทุกหน้าร้าน (index/ค้นหา/หมวดหมู่/สินค้า/track/account/support/how-to/faq/cart), หลังบ้าน 302 ไปล็อกอินเมื่อไม่มี session ตามคาด

---

## §26 ระบบแจ้งเตือนออเดอร์เรียลไทม์หลังบ้าน (Real-time Order Notifications) — 2026-11-20

**เป้าหมาย:** ออเดอร์ใหม่/สลิปใหม่/เปลี่ยนสถานะ เด้งเข้าหลังบ้านทันทีโดยไม่ต้องรีเฟรช พร้อมเสียงแจ้งเตือนรายบัญชี ทุกยศ ตั้งค่าเองได้ แยกกันต่อคน

### สถาปัตยกรรม (ไม่เพิ่มไลบรารีภายนอก)
- ตารางใหม่ `notify_outbox` (คิวเหตุการณ์กลาง: id/type/order_id/order_no/title/meta/created_at) = แหล่งความจริงเดียว → แก้ dup (auto-increment id), catch-up หลังเน็ตหลุด (แถวคงทน), ประวัติ audit, หลายอุปกรณ์อ่านพร้อมกัน
- ตารางใหม่ `admin_notify_prefs` (รายบัญชี: enabled, ev_new/ev_slip/ev_verified/ev_rejected/ev_done/ev_status, desktop, sound_new/slip/status, volume, repeat_count) — lazy-create จากค่าเริ่มต้นกลาง, คอลัมน์ `repeat_count` เพราะ `repeat` เป็น reserved word
- `notify_push()` ใน includes/functions.php ฝัง ณ จุดเกิดเหตุจริง: checkout.php (new_order), order.php (new_order), thanks.php (new_slip), admin/order_view.php (status/done), review_payment() (verified/rejected) — ล้อม try/catch ห้ามทำให้ flow หลักล้ม
- SSE: admin/api/notify_stream.php (PHP ล้วน, session_write_close + heartbeat + วน 70 วิแล้วให้ client ต่อใหม่, ตรวจ connection_aborted)
- Fallback: admin/api/notify_poll.php (since/catch-up + cfg รายบัญชี + counts แบดจ์) — notify.js สลับเองเมื่อ SSE ล้ม 3 ครั้ง หรือเบราว์เซอร์ไม่มี EventSource
- assets/notify.js v4: คิวเสียงไม่เล่นซ้อน, เล่นซ้ำ 1-3 ครั้ง, dedupe ด้วย lastId (localStorage), การ์ดแจ้งเตือน stacking, desktop Notification, แบดจ์เมนู (#sbBadgeOrders) + กระดิ่ง + #statPending อัปเดตสด, ปุ่มปลดล็อกเสียงครั้งแรก, โหมด mute รายเครื่อง
- หน้า admin/notify_prefs.php + เมนูกลุ่มใหม่ "การแจ้งเตือนของฉัน" (ทุกยศเข้าได้ ไม่ผูกกับสิทธิ์ออเดอร์): เลือกเสียงในตัว/อัปโหลด MP3-WAV-OGG, ทดลองฟัง, ปริมาณ 0-100, เปิด/ปิดรายเหตุการณ์, คืนค่าเริ่มต้น
- ลบแท็บ notify เดิมใน admin/settings.php ออก (กันสองแหล่งความจริง) — ค่ากลางเดิมยังใช้เป็น default

### ผลทดสอบจริง (headless Chrome หลาย instance ขนานกัน, session ทดสอบแยกบัญชี)
1. เปิดแดชบอร์ดค้าง + สั่งซื้อจากเบราว์เซอร์ลูกค้า → การ์ด "มีคำสั่งซื้อใหม่เข้ามา" โผลใน ~1 วินาที ไม่ต้องรีเฟรช (mode=sse) + แบดจ์เมนู/ตัวเลขรอดำเนินการอัปเดตสด — ภาพ shot-rt-live.png
2. เสียงดังทันทีและแยกตามเหตุการณ์: ออเดอร์ใหม่=bell, สลิปใหม่=chime, ยืนยัน/สถานะ=coin — 5 เหตุการณ์ต่อเนื่อง plays=5 ไม่ซ้อนกัน (urls ต่อเนื่อง)
3. ออเดอร์ต่อเนื่อง 2 รายการ + สลิป + เปลี่ยนสถานะ + ยืนยันชำระ = events [5,6,7,8,9] การ์ดครบ 5 แบบ ไม่มี dup
4. ตั้งค่ารายบัญชี: บัญชี B ปิด "ออเดอร์ใหม่"+เสียง coin+volume 30 → cfg B เปลี่ยนจริง ขณะที่ A คง bell/70; ดูดชนกันเวลาเดียวกัน A ได้การ์ด+เสียง B เงียบ (events ถึงแต่ถูกกรอง); ปุ่มคืนค่าเริ่มต้นทำงาน
5. เน็ตหลุด/ต่อใหม่: seed lastId ต่ำกว่า max → catch-up ส่งเหตุการณ์ที่พลาดครบถ้วนครั้งเดียวแต่ละ id; โหมด poll(no-sse) ก็รับออเดอร์ได้ (~9 วิ)
6. หลายยศ: OWNER และ MANAGER รับเหตุการณ์เดียวกันได้ทั้งคู่ (ทดสอบขนาน 2 บัญชี + owner catch-up)
7. มือถือ 390px: การ์ดเคยหลุดนอกจอเพราะหน้า admin ไม่ responsive ทำให้ layout viewport โต (748x1619) → แก้ด้วย visualViewport placement (attachFloating) การ์ด/ปุ่มปลดล็อกตรึงในจอจริงทั้ง mobile/desktop — ภาพ shot-rt-mobile4.png
8. ปุ่มปลดล็อกเสียงครั้งแรก: ขึ้นบาร์ → คลิก → เสียงดัง → บาร์หาย; mute รายเครื่อง → การ์ดมาแต่ plays=0
9. ตัวเลขตรง DB: badge/pending = COUNT(status='new') / pending_dash ตรงกันทุกจุดที่ตรวจ (13/13 ฯลฯ)
10. บั๊กที่เจอและแก้ระหว่างทดสอบ: (ก) `'EventSource' in window` เป็น true แม้ค่า undefined → `new EventSource` พังแล้วเงียบ → เพิ่ม try/catch ตกลง poll; (ข) การ์ดหลุดจอ mobile ดังข้อ 7

### ความปลอดภัย
- notify_stream/notify_poll ตรวจ admin_user() + can('orders') ก่อนเสมอ (401/403 ทดสอบแล้ว) — หน้าตั้งค่าเสียงใช้ require_admin() อย่างเดียว (ทุกยศตั้งค่าตัวเองได้โดยไม่เห็นข้อมูลออเดอร์)
- meta ที่ส่งมีเฉพาะชื่อลูกค้า/รายการสินค้า/จำนวน — ไม่ส่งเบอร์/อีเมล; บัญชีไม่มีสิทธิ์ orders ไม่ได้เปิด SSE/poll ตั้งแต่ต้น

### เก็บกวาด + สำรอง
- สำรองก่อนทดสอบ: `20261120-103001`; ก่อนเก็บกวาด: `20261120-110607` (ตรวจแถว DB ผ่านทั้งคู่)
- ลบออเดอร์ทดสอบ 12 รายการ (ลูกค้า "ทดสอบ เรียลไทม์": #63-65,67-75) + order_items/order_logs/order_form_values/payments(#29) + ไฟล์สลิปทดสอบ + แถว outbox ทดสอบ + prefs ทดสอบ (admin 3,4) + session ทดสอบ gssse001-3
- คืนสต๊อกสินค้า #1 เป็น 11 (ถูกตัดจากออเดอร์ทดสอบพอดี 11 ชิ้น)
- **ออเดอร์จริงของเจ้าของ (#57, #62, #66/F66F, #76/025F) และเหตุการณ์ outbox ของเจ้าของ (#10,20,21) คงเดิมทุกแถว**; รายได้กลับเป็น ฿1,217,500 ตรง SQL
- smoke test หลังเก็บกวาด: หน้าร้าน 200, หลังบ้านไม่มี session → 302 ไปล็อกอินตามคาด

---

## 19. รอบปรับปรุง 2026-11-22 (Phase 2 — Mobile UX, ความปลอดภัย, บัญชีลูกค้า)

**เป้าหมาย:** ปรับปรุงของจริงโดยไม่สร้างระบบใหม่ — ลำดับความสำคัญคือ (1) ล็อกอินมือถือ (2) responsive ทุกหน้าลูกค้า (3) บั๊กฟังก์ชัน (4) สมาชิก/ออเดอร์/ชำระเงิน/การแจ้งเตือน (5) UI หลังบ้าน (6) ทดสอบซ้ำรอบสุดท้าย

### 19.1 ความปลอดภัยก่อนแก้
- สำรองก่อนเปลี่ยน: `C:\Users\chok\Backups\GamerShop\20261122-185959-phase2` — ไฟล์เว็บ 313 ไฟล์, dump `shop-before-phase2.sql` ขนาด 966,731 bytes
- ทดสอบทั้งหมดบน `shop_scratch` ผ่าน `http://127.0.0.1:8099/` (`SHOP_DB_NAME=shop_scratch`) — **ไม่ได้ restore/ย้าย/ลบข้อมูลฐาน `shop` จริง**
- ไฟล์ export เก่า `รีเซ็ตค่าเริ่มต้น_VS_Code_2026-11-22_14-07.md` ใช้เป็นข้อมูลอ้างอิงเท่านั้น ตรวจเทียบกับโค้ดจริงก่อนนำไปใช้ทุกครั้ง

### 19.2 สิ่งที่แก้ + สาเหตุต้นตอ

| บริเวณ | สิ่งที่แก้ | สาเหตุต้นตอ |
|---|---|---|
| ล็อกอิน/สมัคร/ลืมรหัส (มือถือ) | ใช้ media query ร่วม `(max-width:640px), (max-width:900px) and (max-height:520px)`, ซ่อนประกาศ/ย่อ header, ฟอร์ม 2 คอลัมน์ใน landscape, input `16px` ป้องกัน iOS zoom | padding/min-height คงที่ + `100vh` ทำให้ปุ่มตกใต้จอในแนวนอน/คีย์บอร์ดขึ้น |
| Portal มือถือ | bottom nav + drawer, ปิดด้วยปุ่ม/backdrop/Esc, แก้ footer/`.sec-list`/`.pay-panel`/`.rev-list`/`.rev-form-grid`/`.portal-notice` | sidebar แบบเดสก์ท็อป + ข้อความยาวยาวทำให้ล้น/ทับกัน |
| แชทช่วยเหลือ | JS clamp `--support-vh = min(visualViewport.height, innerHeight)`, CSS short-height query, ใช้ `width:100%` แทน `100vw`; รวม open/close/pagehide/pageshow เป็น `setChatOpen()` เดียว, กัน widget ซ้ำ, ยกแชทให้พ้น bottom nav ของ Portal | `100vw` รวม scrollbar, `100vh` ไม่ตามคีย์บอร์ด/visual viewport และ state ของปุ่มกับหน้าต่างถูกจัดการคนละที่จึงเพี้ยนตอนเปลี่ยนหน้า/script ซ้ำ |
| Guest chat API | CSRF (419), rate limit 12 ครั้ง/นาที, ชื่อลูกค้าถูก mask, เก็บ session key ใน HttpOnly cookie, restore session แทนสร้างใหม่ทุกครั้งเปิด | endpoint สาธารณะเดิมไม่มี CSRF/rate limit และเก็บ key ใน JS-readable storage |
| การแจ้งเตือนลูกค้า | `api-customer-notify.php` + `customer-notify.js`: poll 3s/20s + `visibilitychange`, toast, badge `data-customer-notify-badge`, prefs; `personalization_enabled` ถูกส่งออก API และควบคุมคำแนะนำสินค้าใน Portal | ไม่มีช่องทางแจ้งเตือนแบบเรียลไทม์/ป้ายสถานะสำหรับลูกค้า |
| แจ้งเตือนหลังบ้าน | `notify.js` มี `pollInFlight` กันยิง poll ซ้ำจาก `startConn`/`startPolling`/`visibilitychange` พร้อมกัน; bump `v=6` | พบ 3 request `notify_poll.php` ภายในเวลาเดียวกันเมื่อเปิดหน้า |
| BASE_URL/INFO | normalize `dirname()` บน Windows (`\` → `/`) ก่อน `rtrim`, กัน trailing backslash; เพิ่ม `data-base` บน `<html>` ของ admin layout | `BASE_URL` ออกมาเป็น `http://127.0.0.1:8099\` → JS `'...8099\';` เกิด `SyntaxError: Invalid or unexpected token` เฉพาะ `admin/support_chat.php` |
| ล็อกอินหลังบ้าน | DB-backed lockout ผ่านตาราง `admin_login_attempts` + session fallback | ไม่มีที่เก็บความพยายามล็อกอิน จึงจัดการข้าม refresh/session ไม่ได้ |
| ไฟล์แนบแชท | เก็บ/ลบไฟล์ `uploads/support/[a-f0-9]{32}.(jpg|png|webp)` หลัง admin ลบ session สำเร็จ (commit แล้วค่อย unlink, log ความล้มเหลว), แก้ void return type ที่ทำให้ fatal | ลบแถว DB อย่างเดียวทิ้งไฟล์ค้าง; `api-support-chat.php` ประกาศ `void` แต่ return ค่า |
| Google Login | เขียน flow/link ครบ (`google_auth.php`, `google_callback.php`, helper ใน `functions.php`) ยืนยัน verified email + ความเป็นเจ้าของออเดอร์ก่อน link; guest checkout ยังใช้ได้; ยังปิดด้วย 503 จนกว่า จะใส่ config | ยังไม่มี Client ID/Secret ของร้าน — ต้องไม่เปิดปล่อยโดยไม่มี config จริง |
| โปรโมสมัครสมาชิก | แสดงแบบไม่รบกวน, ปิดแล้วจำสถานะใน `localStorage` (`gs_signup_promo_seen`), ไม่โชว์หน้า login/index | ป๊อปอัปเดิมรบกวนการล็อกอิน/เรียกดูสินค้า |

### 19.3 ไฟล์ที่เปลี่ยน (ใช้งานจริงแล้ว)
- หน้าลูกค้า: `portal.php`, `customer_chat.php`, `google_auth.php`, `google_callback.php`
- API: `api-support-chat.php`, `api-customer-notify.php`
- โค้ดกลาง: `config.php`, `includes/functions.php`, `setup.php`, `includes/header.php`, `includes/footer.php`
- หลังบ้าน: `admin/login.php`, `admin/support_chat.php`, `admin/_layout_top.php`, `admin/_layout_bottom.php`
- CSS/JS: `assets/customer-portal.css`, `assets/support-chat.css`, `assets/support-chat.js`, `assets/customer-notify.js`, `assets/notify.js`
- Cache version ปัจจุบัน: `customer-portal.css?v=15`, `support-chat.css?v=6`, `support-chat.js?v=5`, `customer-notify.js?v=1`, `notify.js?v=6`, `style.css?v=18`
- ลบไฟล์ชั่วคราวแล้ว: `_responsive_test.php`, `_base_debug.php`, `_csrf_debug.php`, `_mobile_preview.php`, `_chat_test.php`

### 19.4 ผลทดสอบรอบสุดท้าย
- **Syntax:** PHP lint 77/77 ไฟล์ผ่าน (0 error), `node --check` ผ่านทั้ง `support-chat.js`, `customer-notify.js`, `notify.js`
- **Responsive:** วัดที่ 320, 375, 430, 667×375, 812×375, 932×430, 768, 820, 1366, 1920 px — ไม่มี document overflow และไม่มี element ล้นกรอบ; modal กว้าง 277 px ที่ 320 px และ 420 px บนจอใหญ่; ปุ่มล็อกอินอยู่ที่ y≈543/525/525 (portrait) และ y≈278/278/280 (landscape); desktop 768–1920 ไม่เปลี่ยน layout เดิม
- **Console/Network:** หน้า guest (`index`, `product`, `cart`, `login`, `register`, `forgot`, `admin/login`) และ portal ทุกแท็บ + `customer_chat.php` ไม่มี warning/error และไม่มี request 4xx/5xx; หลังบ้าน 9 หน้า (dashboard, orders, products, members, refunds, support chat, settings, logs, team) ผ่านหลังแก้ BASE_URL — console สะอาด, ไม่มี 4xx/5xx
- **Realtime/duplicate:** customer notify ~1 request ใน 4.5 วิ, +1 หลัง `visibilitychange` (รวม 3 request ในช่วง ~22 วิ ทั้ง 200); admin notify 1 request ใน 7 วิหลังใส่ guard (ก่อนหน้าพบ 3 request พร้อมกัน); support chat ตอนเปิด 1 `start` + 1 `poll` ใน 5.2 วิ ไม่ซ้ำ
- **Guest checkout:** สร้างออเดอร์จริงบน scratch `ORD-20261122-5A7D` ชื่อ `Final Guest` เบอร์ `0812345678` ยอด `11.00` ผ่านหน้า thanks; guest ยัง checkout ได้หลังเปิดโค้ด Google/แชท
- **บัญชี/สิทธิ์:** สมัคร `tester03` สำเร็จ; forgot → Admin อนุมัติ → reset token ใช้ครั้งเดียว → เปลี่ยนรหัส → ล็อกอินรหัสใหม่สำเร็จ; revoke session ทำให้ session อื่นหลุด; RBAC SUPPORT เข้า `orders` (200) แต่ `members` (403); ทดสอบ IDOR ด้วยออเดอร์ของบัญชีอื่นไม่รั่วข้อมูลและสร้าง refund ไม่ได้ (`0` แถว)
- **ออเดอร์/คืนเงิน/แนบไฟล์:** link ออเดอร์ด้วย phone+email ที่ verified ได้, เบอร์ผิดถูกปฏิเสธ; refund request → admin approve → notification ทั้ง 2 ประเภทถูกสร้าง; อัปโหลดรูปในแชทแล้วลบ session ทำให้ไฟล์หายจริง (`before=True → after=False`)
- **Lockout/Promo/Personalization:** ใส่รหัสผิด 8 ครั้งแล้วใช้รหัสถูกใน cookie ใหม่ยังถูกบล็อก (ล้าง attempts ใน scratch แล้ว); promo ปิดแล้วอยู่หลัง reload และไม่โชว์ใน login/index; เปิด–ปิด–คืน `personalization_enabled` ส่งผลต่อคำแนะนำใน Portal ตามคาด
- **Google/OAuth guard:** `google_auth.php` และ `google_callback.php` คืน 503 ตามออกแบบจนกว่า จะมี Client ID/Secret

### 19.5 สิ่งที่ยังไม่ผ่าน/ยังทำไม่ได้ (ไม่ใช่บั๊กโค้ดที่ทดสอบแล้ว)
1. **Google Login สด** — ต้องได้ OAuth Client ID/Secret ของโดเมนจริง + ลงทะเบียน redirect URI `BASE_URL/google_callback.php` ก่อน; ตอนนี้ endpoint ถูกปิดด้วย 503 ตั้งใจ
2. **OTP ทาง SMS/อีเมล** — ยังไม่มี provider; forgot password ยังเป็นคำร้องที่แอดมินตรวจแล้วออกลิงก์ใช้ครั้งเดียว (30 นาที) เหมือนเดิม
3. **Migration บน DB จริง** — ตาราง `admin_login_attempts` (และตาราง/คอลัมน์อื่นที่ `setup.php` สร้าง) มีใน scratch แล้ว แต่**ยังไม่ได้รันบน `shop` จริง** ต้องรัน `setup.php` หลังสำรองและได้รับการยืนยัน
4. `shop_verify_pre` เป็น DB เก่าที่ไม่มี `customer_accounts` — **ห้ามนำมารวม/ทับ** กับ `shop`
5. ข้อความ/QR/โลโก้ตัวอย่างและสินค้า id 4 ที่ยังไม่มี variant เป็นงานค้างเดิมจากรอบก่อน ไม่ได้เกิดจาก Phase 2

### 19.6 สิ่งที่ต้อง setup เพิ่มก่อนใช้งานจริง
1. สำรอง `shop` จริง → รัน `setup.php` (หรือ migration เฉพาะตารางที่ขาด) → ตรวจ `SHOW TABLES LIKE 'admin_login_attempts'`
2. ถ้าขึ้นโฮสต์: สร้าง `config.local.php` กำหนด `base_url` ตรง HTTPS จริง (โค้ด BASE_URL รองรับ Windows/local แล้ว)
3. ใส่ `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` ใน environment ของ PHP (หรือ config.local ตามที่ helper อ่าน) แล้วค่อยลบ guard 503
4. ถ้าต้องการ OTP จริง: เลือก provider + ใส่ credential + เปลี่ยนฟอร์ม forgot/reset (ตอนนี้ยังเป็น manual review)
5. แทนที่ QR/บัญชี/โลโก้/ข้อความตัวอย่าง และลบข้อมูลทดสอบใน `shop_scratch` ออกจากเครื่องหากไม่ต้องการเก็บ

### 19.7 สรุปสถานะ
Phase 2 เสร็จตามขอบเขตที่ทดสอบได้บน scratch: **ไม่มี functional fail ในหน้าที่ทดสอบ**; สิ่งที่ "ยังไม่ผ่าน" มีเฉพาะรายการที่รอ config/การยืนยันจากเจ้าของ (ข้อ 19.5) ข้อมูลจริงใน `shop` ไม่ถูกแตะระหว่างรอบนี้ และไฟล์ harness ชั่วคราวถูกลบหมดแล้ว

---

## 20. รอบปรับปรุง 2026-11-22 (Floating Chat — state เปิด/ปิด/ย่อ/เปลี่ยนหน้า)

**เป้าหมาย:** แก้เฉพาะ Floating Chat เดิมให้ปุ่มหายทันทีที่เปิดแชท และกลับมาตำแหน่งเดิมเมื่อปิด/ย่อ/ออกจากหน้า — **ไม่สร้าง widget ใหม่, ไม่แตะ API/DB/ระบบส่งข้อความ/auto-reply/แอดมิน/แจ้งเตือน/ประวัติแชท**

### 20.1 สาเหตุต้นตอ (root cause)
- เดิม `launcher.click` กับ `closeBtn.click` ตั้ง class `.is-open` ของปุ่มและหน้าต่างแยกกัน ไม่มี state กลาง → เมื่อเกิด `pagehide`, bfcache, script โหลดซ้ำ หรือเปลี่ยนหน้าขณะแชทเปิด คลาสของสอง element อาจไม่ตรงกัน ทำให้ปุ่มโผล่ซ้อนทับหน้าต่าง
- `z-index` เดิมของปุ่ม `10060` **สูงกว่า** หน้าต่าง `10050` → ถ้าสถานะเพี้ยนปุ่มจะทับหน้าต่างทันที
- ไม่มี body-level guard จึงไม่มีทางบังคับซ่อนปุ่มถ้าคลาสปุ่มหายไปจากสาเหตุอื่น
- Portal มือถือมี bottom nav สูง ~64 px แต่แชท/ปุ่มยังใช้ `bottom` เดิม → ทับเมนู
- ไม่มี media query สำหรับจอสั้น/แนวนอน (≤520 px สูง) ทำให้หน้าต่างสูงเก้าจอ
- ตั้ง `aria-hidden="true"` ตอน input ยังมี focus → เบราว์เซอร์เตือน warning เรื่อง focus อยู่ใน element ที่ซ่อน

### 20.2 สิ่งที่แก้
| ไฟล์ | การแก้ |
|---|---|
| `assets/support-chat.js` | เพิ่ม duplicate guard (ถ้ามี `.support-chat-launcher` หรือ `.support-chat-window` อยู่แล้วให้ return ทันที); รวมทุกการเปิด/ปิดเป็น `setChatOpen(open)` เดียวที่ตั้ง class/aria/body state พร้อมกัน; `pagehide` ปิดแชท + `pageshow` sync ใหม่; `syncBottomNavOffset()` ตรวจ `.portal-mobile-nav` แล้วเติม `body.support-chat-above-nav`; blur input **ก่อน** ตั้ง `aria-hidden`; หยุด polling interval เมื่อปิด; clamp `--support-vh` ด้วย `min(visualViewport.height, innerHeight)` |
| `assets/support-chat.css` | ลด `z-index` ปุ่มเป็น `10040` (หน้าต่าง `10050` อยู่เหนือเสมอ); เพิ่ม `body.support-chat-open .support-chat-launcher {opacity:0;visibility:hidden;pointer-events:none}` เป็น guard สำรอง; `--support-nav-gap:64px` เฉพาะหน้า Portal มือถือ แล้วบวกเข้า `bottom`/ลบออกจาก `height` ของปุ่มและหน้าต่าง; media query `(min-width:561px) and (max-height:520px)` สำหรับ landscape; ใช้ `width:100%` แทน `100vw`; ปุ่ม close/chip ขนาด 44 px สำหรับแตะบนมือถือ |
| `includes/header.php` | bump `support-chat.css?v=5 → v=6` |
| `includes/footer.php` | bump `support-chat.js?v=4 → v=5` |

**ไม่เปลี่ยน:** `api-support-chat.php`, `customer_chat.php`, `admin/support_chat.php`, `includes/functions.php` (ฝั่งแชท), schema/ข้อมูล `shop` และ `shop_scratch`

### 20.3 หน้าที่ปรับ/มีผล
ทุกหน้าที่โหลด `includes/footer.php` และไม่ใช่ `authScripts` (`login/register/forgot/reset/customer_chat`) — รวม `index.php`, `portal.php`, `product.php`, `cart.php`, `support.php` ฯลฯ; กรณีสำคัญคือ `portal.php` บนมือถือที่มี bottom nav

### 20.4 ผลทดสอบจริง (scratch `http://127.0.0.1:8099/`, browser viewport emulation)
- **ขนาดที่ทดสอบชุดนี้:** 320×568, 390×844, 812×375 (landscape), 1366×768; รวมกับ sweep เดิม 375, 430, 667×375, 932×430, 768, 820, 1920 px จากข้อ 19.4
- **เปิดแชท:** จำนวน widget = 1 ปุ่ม/1 หน้าต่างทุกขนาด; ปุ่ม `visibility:hidden`, `opacity:0`, `pointer-events:none` ทันที; หน้าต่าง `opacity:1`, `.is-open` true, `z-index:10050` เหนือปุ่ม `10040`
- **ปิด/ย่อ (ปุ่ม ×):** ปุ่มกลับมาที่ rect เดิมเป๊ะทุกเคส (เช่น 390×844 → `{t:772,b:830,l:303,r:361}`) และ polling ถูกหยุด
- **เปลี่ยนหน้าขณะเปิด:** ทดสอบทั้งเปลี่ยน `src`, `location.href` แล้ว `history.back()` → หน้าใหม่มี widget เดียว state ปิด ปุ่มโชว์ปกติ ไม่มีปุ่มค้าง
- **เปิดซ้ำ/ย้ำหลายครั้ง:** 4 รอบ open→close ติดต่อกันแล้วค้างเปิด 4.4 วิ → API calls `["start","poll","poll","poll","poll","poll"]` (1 interval, ไม่ซ้ำ); ปิดแล้วปุ่มกลับมา
- **สลับโหมดอัตโนมัติ→แอดมิน:** กด chip “คุยกับแอดมิน” → calls `["start","send"]`, นับ widget 1/1, หน้าต่างยังเปิด ปุ่มยังซ่อน; ปิดแล้วเปิดใหม่ state ปกติ
- **script โหลดซ้ำ:** เสียบ `<script src="/assets/support-chat.js?v=5">` ซ้ำในหน้า Portal → นับ widget ยัง 1/1
- **Geometry หลัง animation settle:** หน้าต่างไม่ทับ bottom nav ทุกเคส (390×844 → bottom 772 vs nav top 779; 320×568 → bottom 496 vs nav top 503; 812×375 → bottom 367 ≤ 375)
- **Console/Network:** warning 0 ตัว (aria-hidden หายหลัง blur ก่อน), request 4xx/5xx = 0 จาก 75 requests ในชุดทดสอบสุดท้าย
- **Syntax:** PHP lint 77/77 ไฟล์ผ่าน (0 error), `node --check` ผ่าน `support-chat.js`, `customer-notify.js`, `notify.js`

### 20.5 ฟังก์ชันผ่าน/ไม่ผ่าน
ผ่านทั้งหมด: เปิด/ปิด/ย่อ/ออกจากหน้า/เปิดซ้ำ/สลับโหมด/ป้องกัน widget ซ้ำ/กันซ้อนกับ bottom nav/ไม่ล้นจอ/console สะอาด **ไม่มีรายการไม่ผ่าน**

### 20.6 Setup ที่ต้องเพิ่ม
ไม่มี migration หรือ config ใหม่ — bump version ใน `header.php`/`footer.php` แล้ว (ถ้าใช้ opcache/CDN ให้ purge `support-chat.css?v=6` และ `support-chat.js?v=5`) รายการรัน `setup.php` บน live ยังเป็นไปตามข้อ 19.6 เหมือนเดิมและไม่เกี่ยวกับการแก้แชทครั้งนี้

### 20.7 สรุป
แก้ component เดิมเท่านั้น ไม่มีข้อมูลจริงใน `shop` ถูกแตะ ทดสอบบน `shop_scratch` ทั้ง mobile/desktop แล้วลบ harness `_chat_test.php` ออกเรียบร้อย


---

## 21. รอบปรับปรุง 2026-12-12 (แก้บั๊กตรวจสลิปหลังบ้าน + แจ้งเตือนเรียลไทม์หลายแท็บ + Migration Live DB)

**เป้าหมาย:** แก้ปัญหาการกดยืนยัน/ปฏิเสธสลิปในหลังบ้านแล้วเด้ง error "ผลการตรวจสอบไม่ถูกต้อง", แก้บั๊กระบบแจ้งเตือนเรียลไทม์แอดมิน (`notify.js` + `notify_stream.php`), อัปเดตตาราง/ตัวเลขสดโดยไม่ต้องรีเฟรช และรัน migration ที่ขาดบนฐานข้อมูล `shop` จริง

### 21.1 สาเหตุต้นตอและสิ่งที่แก้ไข

| บริเวณ | สาเหตุต้นตอ | สิ่งที่แก้ |
|---|---|---|
| ตรวจสลิปหลังบ้าน (`assets/admin-modern.js?v=2`, `admin/payments.php`, `admin/order_view.php`, `admin/_layout_bottom.php`) | `admin-modern.js` สั่ง `button.disabled = true` ทันทีใน event `submit` ทำให้เบราว์เซอร์ตัดค่า `name="decision" value="verified"` / `"rejected"` ออกก่อนส่ง POST (กระทบปุ่ม submit ที่มี `name=` ทั้งหมด เช่น `customer_refunds.php`, `customer_requests.php`, `notify_prefs.php`, `product_edit.php`) | เปลี่ยนเป็น event delegation ตรวจ `ev.defaultPrevented`, กันกดซ้ำด้วย `form.dataset.submitting`, และเลื่อนการ disable ปุ่มด้วย `setTimeout(..., 0)` หลังเบราว์เซอร์จัดเก็บ POST payload แล้ว พร้อมคืนสถานะปุ่มเมื่อ `pageshow`/timeout; เปลี่ยน `[data-confirm]` และ `[data-reject]` เป็น event delegation เพื่อรองรับการรีเฟรช DOM สด |
| แจ้งเตือนหลายแท็บ (`assets/notify.js?v=7`) | (1) สร้าง `BroadcastChannel('gs_notify_bus')` ไว้แต่ไม่มี `bus.onmessage` และ `handleEvent()` ไม่ได้ broadcast เหตุการณ์ให้แท็บลูก ทำให้แท็บอื่นไม่เด้งจนกว่ารีเฟรช (2) `data.events.forEach(handleEvent)` ส่ง index (`1, 2, ...`) เข้าพารามิเตอร์ `remote` ทำให้รายการที่ 2 เป็นต้นไปไม่อัปเดต `lastId` และไม่เล่นเสียง (3) เมื่อ `localStorage.gs_unlocked='1'` จากรอบก่อนแต่เบราว์เซอร์บล็อก autoplay รอบใหม่ `showUnlock()` ถูกข้ามเพราะเช็ก `if (unlocked)` | เชื่อม `bus.onmessage` + `broadcast({ kind: 'event', ev })` + `leader_drop` + `storage` sync, แก้เป็น `data.events.forEach(ev => handleEvent(ev, false))`, กู้คืนปุ่มปลดล็อกเสียง `#gsUnlockBar` อัตโนมัติเมื่อ `play()` ถูกบล็อก (`audioBlocked`), ล้าง listener/MutationObserver ใน `attachFloating` กัน memory leak, อัปเดตดรอปดาวน์ `#fxNotice` สด, รองรับ event `online` และสลับกลับ SSE อัตโนมัติ |
| รีเฟรชข้อมูลสด (`admin/orders.php`, `admin/index.php`, `admin/payments.php`, `admin/api/notify_stream.php`) | การรีเฟรชสดเดิมอัปเดตเฉพาะ `tbody` ของตาราง แต่ไม่อัปเดตหัวข้อจำนวน/แถบ `.queue-bar`/ตัวเลขแดชบอร์ด/หน้าคิวตรวจสลิป และทำ checkbox bulk-delete ค้าง | เพิ่ม ID เป้าหมาย (`ordersHeading`, `ordersQueueBar`, `ordersListWrap`, `statOrdersToday`, `statOrdersAll`, `statRevenue`, `dashRecentCard`, `paymentsPendingCard`, `paymentsHistoryCard`), คงสถานะ checkbox ที่เลือกไว้ + ไม่เขียนทับคิวตรวจสลิปขณะพิมพ์หมายเหตุ, เปลี่ยน bulk checkbox เป็น event delegation, ปรับ `notify_stream.php` (`ob_implicit_flush`, `ignore_user_abort(false)`, รอบ 55 วินาที) |
| ฐานข้อมูลจริง `shop` | ตาราง `admin_login_attempts` มีเฉพาะใน `shop_scratch` ยังไม่ได้สร้างบน `shop` จริง | สำรองก่อนแก้ (`20261212-164609`) แล้วสร้างตาราง `admin_login_attempts` บน `shop` (ตรวจพบ `idx_payment_status` มีอยู่แล้ว) — ไม่แตะข้อมูลออเดอร์/สลิปจริง |

### 21.2 ผลทดสอบจริง
- **Syntax & Smoke:** `php -l` ผ่านครบ 8 ไฟล์ที่เกี่ยวข้อง, `node --check` ผ่านทั้ง `admin-modern.js` และ `notify.js`, HTTP smoke หน้าร้าน/หลังบ้าน/asset ใหม่ (`admin-modern.js?v=2`, `notify.js?v=7`) + `/iphone16/` คืน 200 (protected 302, API no-auth 401)
- **E2E ตรวจสลิป (`shop_scratch` บน Chrome จริง):**
  - กดปุ่ม **"ยืนยันชำระเงิน"** ใน `admin/payments.php` → ได้ flash **"ยืนยันการชำระเงินแล้ว"** และ DB อัปเดต `payments.status=verified`, `orders.payment_status=verified`, `orders.status=paid`
  - กดปุ่ม **"สลิปไม่ผ่าน"** ใน `admin/order_view.php` → ได้ flash **"บันทึกว่าหลักฐานการชำระเงินไม่ผ่านแล้ว"** และ DB อัปเดต `payments.status=rejected`, `orders.payment_status=rejected`
- **E2E แจ้งเตือนหลายแท็บ (Apache จริงบน Chrome 2 แท็บพร้อมกัน):**
  - แท็บ 1 (Dashboard) เป็น SSE Leader (`mode=sse`), แท็บ 2 (Orders) เป็น Follower (`mode=init`, ไม่เปิด SSE ซ้ำ)
  - ใส่เหตุการณ์ทดสอบพร้อมกัน 2 รายการ → แท็บ 1 ได้ครบ 2 การ์ด + เล่นเสียง + อัปเดต `lastId` ถึงรายการสุดท้าย; แท็บ 2 ได้ครบ 2 การ์ดผ่าน `BroadcastChannel` โดยไม่เล่นเสียงซ้ำ (`plays=0`)
  - จำลอง Autoplay blocked ขณะ `gs_unlocked=1` → ปุ่ม `#gsUnlockBar` แสดงขึ้นมาให้กดเปิดเสียงได้ปกติ
  - Console errors = **0** ทุกแท็บ; ลบแถวทดสอบทั้งหมดและยืนยันข้อมูลจริงใน `shop` คงเดิม 100%


---

## 22. รอบปรับปรุง 2026-12-12: แทนที่ระบบแชทเก่าด้วย iPhone 18 Pro Max UI V2.2 + ช่องติดต่อแอดมินโดยตรง & โทรออนไลน์ (WebRTC)

**เป้าหมาย:** แทนที่ Floating Chat เดิม (`/iphone16`) ด้วย iPhone UI V2.2 (กรอบ Titanium Pro Max, ปุ่มด้านข้าง 5 ปุ่ม, Dynamic Island, เวลา `Asia/Bangkok`) เชื่อมระบบจริงทั้งหมด (แชท, โปรไฟล์, คลังรูปส่วนตัว, สินค้า, ออเดอร์) และเพิ่มช่องพิเศษ **ติดต่อแอดมินโดยตรง + โทรออนไลน์ทันที + นัดเวลาสำหรับยศสูงกว่าผู้จัดการ**

### 22.1 Schema / Migration แบบ Additive (ไม่แตะข้อมูลร้านเดิม)
- `customer_accounts`: เพิ่มคอลัมน์ `avatar_photo_id INT UNSIGNED NULL` (reuse ตารางสมาชิกเดิม)
- `customer_photos`: คลังรูปส่วนตัวของสมาชิกแต่ละคน เก็บไฟล์จริงใน `uploads/customer_photos/<account_id>/` (บล็อก direct access ด้วย `.htaccess` และเสิร์ฟผ่าน `customer_photo.php` ตรวจเจ้าของทุกครั้ง)
- `admin_contacts`: รายชื่อและเบอร์ติดต่อแอดมิน ผูกกับ `admins.id` + `admin_roles.level` จริง, สถานะ `is_online` / `allow_web_call`
- `admin_contacts_access`: สิทธิ์ `manage_admin_contacts` ที่เจ้าของร้าน (`OWNER`) อนุญาต/เพิกถอนให้แอดมินระดับอื่น (เช่น `SUPER_ADMIN`) ได้
- `admin_call_requests`: คำขอนัดวันเวลาโทรหาแอดมินระดับสูงกว่าผู้จัดการ (`role_level > 60`: `SUPER_ADMIN` 80 / `OWNER` 100) — รองรับทั้งสมาชิกและ Guest (ผ่าน HttpOnly cookie `gs_call_guest`)
- `admin_voice_calls`: เซสชันและสัญญาณ WebRTC (`offer_sdp`, `answer_sdp`, `caller_ice`, `callee_ice`) สำหรับโทรเสียงออนไลน์ผ่านเบราว์เซอร์

### 22.2 ไฟล์ที่สร้างและแก้ไข
- **Backend / APIs:** `includes/phone_hub.php`, `customer_photo.php`, `api-phone-profile.php`, `api-phone-photos.php`, `api-phone-shop.php`, `api-admin-contacts.php`, `api-call.php`
- **Admin Panel:** `admin/contacts.php` (จัดการรายชื่อ/เบอร์, อนุมัติคำขอนัดโทร, กำหนดสิทธิ์เฉพาะเจ้าของร้าน, ประวัติสายโทร), `assets/admin-call.js` (ป๊อปอัปรับสายเรียกเข้า WebRTC + เสียงริงโทนเด้งทุกหน้าแอดมินผ่าน SSE), `admin/_layout_top.php`, `admin/_layout_bottom.php`, `assets/notify.js?v=8`
- **Phone UI V2.2 & Storefront Integration:** `phone-ui/index.php`, `phone-ui/phone.css?v=2`, `phone-ui/phone-call.js`, `phone-ui/phone-app.js`, `assets/support-chat.js?v=12`, `assets/support-chat.css?v=11`, `includes/header.php`, `includes/footer.php`, `config.php` (`BASE_URL` รองรับ `/phone-ui` + `Permissions-Policy: microphone=(self)`), `setup.php`

### 22.3 ผลทดสอบจริง
- **Syntax:** `php -l` ผ่าน 15/15 ไฟล์, `node --check` ผ่าน 5/5 ไฟล์
- **Multi-Account & IDOR (`shop_scratch`):** ทดสอบ 2 บัญชี (A และ B) — A แก้ไขชื่อ/อัปโหลดรูป/ตั้งรูปโปรไฟล์ได้จริง, B ถูกบล็อกทุกทางเมื่อพยายามอ่านรูป A (`404`), ตั้งรูปโปรไฟล์ (`403`), หรือลบรูป A (`403`)
- **RBAC รายชื่อแอดมิน:** ลูกค้าทั่วไปถูกบล็อก (`401`), `MANAGER` ที่ไม่ได้รับอนุญาตจากเจ้าของร้านถูกบล็อก (`403`), `OWNER` เพิ่ม/แก้ไขเบอร์แล้วอัปเดตที่หน้าโทรศัพท์ทันที (`200`)
- **กติกาสิทธิ์การโทร & WebRTC Signaling:**
  - โทรหาระดับ `MANAGER (60)` → โทรออนไลน์ได้ทันที (`200 ringing`) → แอดมินเห็นสายเรียกเข้าทันที → กดรับสายแลกเปลี่ยน SDP สำเร็จ (`active`) → วางสาย (`ended`)
  - โทรหาระดับ `OWNER (100)` โดยยังไม่นัดหมาย → ถูกบล็อก (`403 appointment_required`) และซ่อนเบอร์โทรจริง
  - ส่งคำขอนัดหมาย (`pending`) → ยังถูกบล็อก (`403`) จนกว่าแอดมินจะอนุมัติ (`approved`) → หลังอนุมัติปลดล็อกทั้งเบอร์โทรและปุ่มโทรออนไลน์ทันที (`200 ringing`)
- **Browser & Responsive (Apache จริงบน Chrome):** Desktop `1366×768` + Mobile `390×844` + Standalone `/shop/phone-ui/` — ตัวเครื่อง Titanium + ปุ่มข้าง 5 ปุ่ม + Dynamic Island + เวลาไทย `Asia/Bangkok` + รายชื่อแอดมินจริง 4 คน, แอปรูปภาพไม่มีคำแนะนำสินค้า, Console error = **0**, Network 4xx/5xx = **0**

### 22.4 ข้อจำกัดที่ควรทราบ
- **ไมโครโฟน WebRTC:** เบราว์เซอร์อนุญาตไมโครโฟนเฉพาะบน `localhost` หรือ `HTTPS` (เช่น Cloudflare Tunnel / โดเมนจริง) หากเปิดผ่าน LAN IP ที่เป็น HTTP ธรรมดา ระบบจะสลับแจ้งสถานะรับสายและมีปุ่มโทรเบอร์ `tel:` สำรองให้ใช้งานต่อได้ทันที
- **เบอร์โทรเริ่มต้นใน `admin_contacts`:** ถูกตั้งค่าเริ่มต้นจากเบอร์ร้าน (`094-431-7629`) สามารถเข้าไปแก้ไขเบอร์เฉพาะของแอดมินแต่ละคนได้ที่ [admin/contacts.php](file:///C:/xampp/htdocs/shop/admin/contacts.php)


---

## 23. รอบปรับปรุง 2026-12-12: PromptPay Dynamic QR ล็อกยอดอัตโนมัติ, แชทออโต้ 24 ชม. ค้นราคาจริง, TURN Server และ Daily Backup อัตโนมัติ

**เป้าหมาย:** เติมความพร้อมสำหรับการใช้งานจริงในเครื่อง (Local + พร้อมขยายเป็น 24 ชม.) โดยไม่แตะข้อมูลสินค้า/หมวดหมู่/รายชื่อแอดมินเดิม และคงระบบตรวจสอบสลิปโดยแอดมินหลังบ้านไว้ตามเดิม

### 23.1 สิ่งที่พัฒนาและติดตั้ง
1. **PromptPay Dynamic QR ล็อกยอดเงินอัตโนมัติ (EMVCo Standard + Pure-PHP QR Generator)**
   - สร้าง `includes/promptpay_qr.php`: ตัวสร้าง EMVCo PromptPay Payload (รองรับเบอร์มือถือไทย 10 หลัก, บัตรประชาชน 13 หลัก, e-Wallet 15 หลัก + CRC-16/CCITT-FALSE) พร้อม Pure-PHP ISO/IEC 18004 QR Code (Model 2, ECC Level M, V1–V10) แบบ SVG/PNG ในตัว 100% ไม่ง้อ CDN ภายนอก
   - อัปเดต `admin/settings.php` (`#payment`): เพิ่มช่องตั้งค่า `promptpay_id`, สวิตช์เปิดใช้งาน `promptpay_dynamic_enabled` และแสดงตัวอย่าง QR ล็อกยอด ฿100.00 (ค่าเริ่มต้นปิดไว้จนกว่าเจ้าของร้านจะกรอกเลขพร้อมเพย์จริง)
   - อัปเดต `thanks.php`: เมื่อเปิดใช้งานจะแสดงการ์ด `Thai QR Payment • PromptPay (ล็อกยอดอัตโนมัติ)` พร้อมปุ่ม **"📥 บันทึกรูป QR (PNG)"**, ปุ่ม **"คัดลอกเลขพร้อมเพย์"**, ช่องดูรูป QR สำรองของร้าน และคงฟอร์มแนบสลิปให้แอดมินตรวจเองเหมือนเดิม 100%
2. **อัปเกรดแชทตอบอัตโนมัติ 24 ชม. (`api-support-chat.php`) + แชร์ตัวค้นหาคำพ้องไทย/อังกฤษ (`includes/catalog_search.php`)**
   - สร้าง `includes/catalog_search.php` ใช้ร่วมกันระหว่าง `api-phone-shop.php` และ `api-support-chat.php`
   - ลูกค้าพิมพ์ถามราคาหรือพิมพ์ชื่อเกม (เช่น `"เติมฟีฟายเท่าไหร่ครับ"`, `"พับจี"`, `"RoV"`, `"โรบล็อก"`) ระบบค้นหาสินค้าจริง + ราคาเริ่มต้นจาก `product_min_prices()` + แพ็กเกจจริงสูงสุด 4 แพ็กตอบทันที (แก้ปัญหาเดิมที่แสดง `0.00 บาท` สำหรับสินค้าแบบแพ็กเกจ)
   - หากลูกค้าล็อกอินและถามเช็กออเดอร์โดยไม่พิมพ์เลข ระบบช่วยดึงสถานะออเดอร์ล่าสุดในบัญชี (`customer_order_links` / `customer_phone`) มาตอบทันที
   - ข้อความต้อนรับ/ส่งต่อแอดมินแนะนำให้กดปุ่ม **`📞 ติดต่อแอดมิน`** ในหน้าจอ iPhone เพื่อโทรออนไลน์หาผู้จัดการได้ทันที พร้อมแนบเบอร์โทร/LINE ร้านจาก `website_settings`
3. **ตั้งค่า TURN Server แบบทางเลือกสำหรับระบบโทรออนไลน์ (`#voice_call`)**
   - เพิ่มฟังก์ชัน `phone_hub_ice_servers()` ใน `includes/phone_hub.php` (STUN ฟรี + TURN จาก `website_settings`)
   - เพิ่มการ์ดตั้งค่า `turn_urls`, `turn_username`, `turn_credential` ใน `admin/settings.php#voice_call`
   - ส่ง `iceServers` เข้า `phone-ui/index.php` (`phone-call.js?v=5`) และ `admin/_layout_bottom.php` (`admin-call.js?v=5`) โดยคงระบบสำรอง HTTPS Audio Relay อัตโนมัติไว้ตามเดิม
4. **ปรับปรุง Windows Scheduled Task สำรองข้อมูลอัตโนมัติ (`GamerShop-Daily-Backup`)**
   - ตรวจพบว่า Task เดิม (`03:00` น. ทุกวัน) ตั้ง `StartWhenAvailable=False` และ `DisallowStartIfOnBatteries=True` ทำให้ข้ามการสำรองข้อมูลในวันที่ปิดเครื่องตอนตี 3
   - อัปเดตเป็น `StartWhenAvailable=True`, `DisallowStartIfOnBatteries=False`, `StopIfGoingOnBatteries=False` เพื่อให้รันสำรองข้อมูลอัตโนมัติทันทีที่เปิดเครื่องครั้งถัดไป

### 23.2 ผลทดสอบจริง
- **PromptPay EMVCo & ISO/IEC 18004 QR Verification:** ตรวจ Format Bits (M, Mask 0..7) ตรงตามมาตรฐาน ISO 8/8, Round-trip Decode อ่าน Payload 84 ตัวอักษร + CRC-16 ตรง 100% และ Reed-Solomon Syndromes = 0 ทั้ง 2 บล็อก
- **Syntax:** `php -l` ผ่าน 9/9 ไฟล์, `node --check` ผ่าน 2/2 ไฟล์
- **E2E (`shop_scratch` + Headless Chrome CDP):**
  - แชท `"เติมฟีฟายเท่าไหร่ครับ"` → ตอบ `เติมเพชร Free Fire — เริ่มต้น ฿11.00 | แพ็กเกจ: 33 เพชร (฿11.00)...`
  - แชท `"พับจี"` → ตอบ `เติม UC PUBG Mobile — เริ่มต้น ฿35.00 | แพ็กเกจ: 60 UC (฿35.00)...`
  - แชท `"มีสินค้าอะไรบ้าง"` → แสดงสินค้ายอดนิยมพร้อมราคาจริงไม่เป็น 0.00
  - แชท `"ขอคุยกับแอดมิน"` → แนะนำ `📞 ติดต่อแอดมิน` + เบอร์/LINE ร้าน และเปลี่ยนสถานะเป็น `awaiting_admin`
  - หน้า `thanks.php` แสดง PromptPay QR ล็อกยอด `฿199.50` คมชัด (`232×232px`), ปุ่มบันทึก PNG/คัดลอกเลขพร้อมเพย์/แนบสลิปครบ, Console errors = **0**
  - TURN Server ถูกส่งเข้า `GS_PHONE_CFG.iceServers` ถูกต้อง
- **Regression บนระบบจริง (`http://localhost/shop/`):** หน้าหลัก, `api-phone-shop.php?q=ฟีฟาย`, `phone-ui/index.php` ทำงานปกติ 100%, ฐานข้อมูลจริง `shop` ไม่ถูกแตะต้อง (สินค้า `#9`, หมวดหมู่, ออเดอร์จริงคงเดิม)


---

## 24. รอบปรับปรุง 2026-12-12: ระบบผู้ดูแลออเดอร์ในแชท + ค้นหาเลขออเดอร์ 2 รูปแบบ และระบบเช่าเว็บไซต์แบบหลายร้าน (Central Multi-Tenant Website Rental Platform)

### 24.1 อัปเกรดการแสดงผู้ดูแลออเดอร์ & รูปแบบเลขออเดอร์
- สร้าง `includes/order_audit_helper.php`: รองรับเลขออเดอร์ทั้งรูปแบบใหม่ (`ORD-20261212-24D5`), รูปแบบเดิม (`ORD20261212-24D5`), ไม่มีขีด และข้อความคัดลอกทั้งบรรทัด (`เลขที่คำสั่งซื้อ ORD-...`) พร้อมดึงชื่อ/ตำแหน่งผู้ดูแลจริง (`เจ้าของร้าน`, `ผู้จัดการ (รีโอ)` ฯลฯ) จาก `order_logs` และ `payments`
- อัปเดต `api-support-chat.php`, `assets/support-chat.js?v=16`, `phone-ui/phone-app.js?v=6`, `phone-ui/phone.css?v=9`, `api-phone-shop.php`, `track.php`, `admin/orders.php` ให้แสดงทั้งชื่อผู้ตอบกลับแชทแอดมิน (`👤 เจ้าของร้าน`) และผู้ดูแล/ผู้ยกเลิก/ผู้อนุมัติออเดอร์

### 24.2 ระบบเช่าเว็บไซต์แบบหลายร้าน (Central Website Rental Platform)
- **Migration แบบ Additive 100% (ไม่แตะ 62 ตารางเดิมของร้านหลัก):**
  - `migrations/rental_platform_up.sql` & `migrations/rental_platform_rollback.sql`: เพิ่ม 18 ตารางใหม่ (`rental_plans`, `tenants`, `tenant_domains`, `tenant_subscriptions`, `tenant_payments`, `tenant_roles`, `tenant_users`, `tenant_settings`, `tenant_banners`, `tenant_categories`, `tenant_products`, `tenant_product_packages`, `tenant_customers`, `tenant_orders`, `tenant_order_items`, `tenant_chat_sessions`, `tenant_chat_messages`, `tenant_audit_logs`)
  - ทดสอบ Dry-run (`62 → 80 → 62`) บน `shop_scratch` ผ่านสมบูรณ์ก่อนติดตั้งบน `shop`
- **ไฟล์ที่สร้างและเชื่อมต่อ:**
  - Core Engine & Routing: `includes/rental_platform.php`, `.htaccess` (`^s/<slug>`), `tenant_router.php` (พร้อมรองรับ Subdomain ในอนาคตผ่าน `tenant_domains`), `tenant_media.php` (แยกโฟลเดอร์ `uploads/tenants/<tenant_code>/` พร้อมตรวจสิทธิ์และป้องกัน path traversal)
  - หน้าร้านหลัก & สมัครเช่า: เพิ่มเมนูและหมวดหมู่ **“เช่าเว็บไซต์”** ใน `includes/header.php` และ `index.php` (ไม่แก้หมวดหมู่/สินค้าเดิม) + หน้า `rental.php` (ภาพตัวอย่าง, 12 ฟีเจอร์, 3 แพ็กเกจ, ฟอร์มสมัครเช็ก slug เรียลไทม์, PromptPay QR/แนบสลิป, เช็กสถานะสัญญา)
  - ศูนย์กลาง Super Admin: `admin/rentals.php` + เมนูกลุ่ม **“ศูนย์กลางเช่าเว็บไซต์”** ใน `admin/_layout_top.php` (เฉพาะ `OWNER`/`SUPER_ADMIN` — ภาพรวม KPI, อนุมัติเปิดร้านอัตโนมัติ, สร้างร้านจำลอง/เช่าทันที, ตรวจสลิปค่าเช่า/ต่ออายุ, ระงับ/เปิดใช้, เปิด-ปิดฟีเจอร์รายร้าน, จัดการแพ็กเกจ, Audit Logs)
  - พื้นที่ร้านเช่าครบ 12 ระบบ: `tenant/storefront.php`, `tenant/admin.php`, `tenant/chat_api.php` (หน้าร้านธีม Blue Neon, สั่งซื้อ+PromptPay QR+แนบสลิป, ติดตามออเดอร์, ระบบสมาชิก, แชทสด, หลังร้านแยก Session ตาม `tenant_id` ครบสินค้า/แพ็กเกจ/ออเดอร์/ลูกค้า/พนักงาน+สิทธิ์/แชท/ตั้งค่า+แบนเนอร์/รายงานยอดขาย/ต่ออายุ)
  - คู่มือการใช้งาน: `RENTAL_SYSTEM_GUIDE_TH.md`

### 24.3 ผลทดสอบจริง (Cross-Tenant Security, E2E & Responsive)
- `php -l` ผ่าน 11/11 ไฟล์
- ทดสอบร้านจำลอง 2 ร้าน (`shop001` และ `shop002`) บน `shop_scratch`:
  - สมัครเช่า → บล็อกคำสงวน (`admin`) และบล็อกชื่อซ้ำ (`shop001`) → อนุมัติสร้างพื้นที่ร้านอัตโนมัติ
  - **Cross-Tenant Security PASS 100%:** แอดมินร้าน A เข้าหลังร้านร้าน B ไม่ได้, ส่ง POST ลบสินค้าร้าน B ไม่ได้, path traversal ผ่าน `tenant_media.php` ถูกบล็อก (`404`), หน้าร้านและแชทแยกข้อมูลเด็ดขาด
  - **Expiry Preservation PASS:** ร้านหมดอายุถูกระงับหน้าร้าน (`503`) อัตโนมัติโดยไม่ลบข้อมูลร้าน/สินค้า
  - **Responsive Desktop (`1366px`) & Mobile (`390px`) PASS:** ไม่มี horizontal overflow, Console errors = `0`
  - **Live Apache Verification:** `/shop/rental.php` (HTTP 200) และ `/shop/s/<slug>` `.htaccess` rewrite ทำงานจริง, ตารางเดิม 62 ตารางและข้อมูลร้านหลัก (`products=18`, `orders=2`) คงเดิม 100%
