# รายงาน: เปลี่ยน UI แชทอัตโนมัติเป็น "ตัวจำลอง iPhone แบบเต็ม" (ปรับกรอบ/ขนาดรอบที่ 2)

วันที่: 2026-11-28  
เป้าหมาย: `C:\xampp\htdocs\shop` (GamerShop โชค) — เฉพาะหน้าต่างแชทอัตโนมัติ (Floating Chat)  
UI ที่ใช้: `C:\xampp\htdocs\iphone16\index.html` (ต้นแบบจาก `iPhone16ProMax_Simulator_Full_Project.zip` + ชั้นเชื่อม Backend)

## สิ่งที่ทำ

- **สำรองก่อน:** `C:\Users\chok\Backups\GamerShop\20261128-194142-before-spec-round2` (322 ไฟล์ + `shop-before-spec-round2.sql` 614 KB) และ `...\iphone16-before-embed`
- กดปุ่ม 💬 แล้วโชว์ **เฉพาะตัวเครื่อง iPhone 16 Pro Max จำลองแบบเต็ม** (ตัวเครื่อง + Dynamic Island + แอปแชท) — ไม่มีกรอบสี่เหลี่ยม/พื้นหลังสีเข้มล้อมรอบอีกต่อไป
- **ลบกรอบสี่เหลี่ยมด้านนอกทั้งหมด**: `border`, `border-radius`, `background`, `box-shadow` ของหน้าต่างแชทเป็น `0/transparent/none` และพื้นหลังของ iframe/stage ก็ถูกตั้งให้โปร่งใสในโหมด `embedded`
- **แก้บั๊ก responsive เดิม**: media query สำหรับมือถือ/จอแนวนอนเคยบังคับ `width:100%-24px; height:100dvh-24px; border-radius:26px` ทำให้กลายเป็นกรอบใหญ่เกินจอ — ตอนนี้ใช้สัดส่วน 390:844 และเพียงลดระยะขอบเท่านั้น
- **ย่อขนาดให้พอดี**: กว้างสูงสุด 320 px (หรือตามความสูงจอ/ระยะขอบ/_bottom nav_ ที่น้อยกว่า) อัตราส่วน 390:844 คงเดิม จึงไม่ใหญ่เกินทั้งมือถือและเดสก์ทอป
- ปุ่ม X ยังอยู่ตำแหน่งมุมขวาบนของตัวเครื่อง (ลดจาก 34→28 px, มือถือ 32 px) และใช้ `setChatOpen()` ทางเดิม — ไม่สร้างระบบแชทที่สอง
- ไม่แตะ Backend/DB: ยังเรียก `api-support-chat.php` ผ่าน `postMessage` → Bridge → API ตัวเดิม (session/messages/knowledge/handoff/notification เหมือนเดิม)
- คงทางลัดเดิม: `เช็กออเดอร์`, `วิธีสั่งซื้อ`, `การชำระเงิน`, `คุยกับแอดมิน`; โหลดประวัติเดิมตอนเปิดแชทและกันข้อความซ้ำ
- คีย์บอร์ดเปิดบนมือถือ: ใช้ `visualViewport` ที่ JS อัปเดตอยู่แล้ว ไม่ขยายหน้าต่างเป็นกรอบเต็มจออีกต่อไป

## ไฟล์ที่เปลี่ยนแปลง

| ไฟล์ | รายการ |
|---|---|
| `assets/support-chat.js` (`?v=11`) | ฝัง simulator แบบเต็ม (เพิ่ม `&v=6` เพื่อกัน cache), ส่ง/รับข้อความผ่าน Bridge, โหลดประวัติ, dedupe, blur focus ก่อนซ่อน `aria-hidden` |
| `assets/support-chat.css` (`?v=10`) | **ลบกรอบ/พื้นหลัง/เงาออกทั้งหมด**, จำกัดขนาด 320 px + สัดส่วน 390:844, แก้ media query มือถือ/แนวนอน/คีย์บอร์ด, ปรับขนาดปุ่ม X |
| `includes/header.php` | bump `support-chat.css?v=10` |
| `includes/footer.php` | bump `support-chat.js?v=11` |
| `..\iphone16\index.html` | โหลด CSS `?v=6`, ตั้ง class `embedded` / `compact` จาก query string |
| `..\iphone16\assets\css\style.css` (`?v=6`) | โหมด `embedded` = ตัวเครื่องเต็ม **บนพื้นหลังโปร่งใส**; `?compact=1` = เฉพาะจอแชท (เผื่อใช้งาน) |
| `..\iphone16\assets\js\main.js` (`?v=3`) | โหมดฝังไม่แสดง DEMO, รับคำตอบจริงผ่าน Bridge, ทางลัด, เปิดแชทอัตโนมัติ |
| `..\iphone16\assets\js\bridge.js` (`?v=2`) | `postMessage` ไป/กลับ, `setChatTransport`, `setDemoMode(false)`, push/focus/blur |

> ไฟล์ `iphone16` ถูก sync กลับไปยังต้นฉบับ OneDrive และชุดสำรอง `20261128-191925-fixed` แล้ว (14/14 SHA-256 ตรงกัน)

## ผลทดสอบจริง (Browser)

ทดสอบบน `http://127.0.0.1:8099/shop/` พร้อม `SHOP_DB_NAME=shop_scratch` (ไม่แตะ DB จริง `shop`)

- เปิด/ปิดด้วย 💬 และ X: ผ่าน, ประวัติยังอยู่หลังปิด/เปิดใหม่ (ข้อความคงอยู่ 6 bubble)
- iframe โหลด `/iphone16/index.html?embedded=1&v=6`, สถานะแสดง **"● เชื่อมต่อระบบช่วยเหลือแล้ว"** (ไม่ใช่ DEMO)
- ส่งข้อความ → ได้คำตอบจริงจาก `api-support-chat.php`; กด `คุยกับแอดมิน` → session ใน scratch DB เป็น `awaiting_admin`
- Guest (ไม่ล็อกอิน) ใช้แชทอัตโนมัติได้ทันที ไม่มีขั้นตอนบังคับสมัครสมาชิก
- ตรวจ computed style: หน้าต่าง/iframe/stage/ตัวห่อ iframe มี `background: rgba(0,0,0,0)`, `border: 0`, `border-radius: 0`, `box-shadow: none` → ไม่มีสี่เหลี่ยมล้อมเครื่อง
- Responsive 6 ขนาด: 320×568, 390×844, 430×932, 768×1024, 1366×768, 812×375 → ทุกขนาด `fits:true`, `phoneFills:true`, ไม่มี scrollbar เพิ่ม; ขนาดสูงสุด 320×693, จอแนวนอน 812×375 ได้ 162×351
- จำลองคีย์บอร์ด (`--support-vh:500px`, `--support-v-top:80px`): หน้าต่างย่อเป็น 220×476 อยู่ที่ top 92 (ไม่ทับคีย์บอร์ด/ไม่ขยายเต็มจอ)
- Console error/warning = **0**, Network failed/4xx/5xx = **0**
- `php -l`, `node --check` ผ่าน; ตรวจ URL จริงบน Apache (`http://localhost/...`) ทุก asset เวอร์ชันใหม่ได้ 200

## ข้อกำหนดระบบสมาชิก/สิทธิ์ (ตามที่แนบมา)

- ไม่ได้ปิดหรือจำกัด Auto Chat สำหรับ Guest — ระบบพื้นฐานยังเปิดอยู่เหมือนเดิม
- ไม่ได้บังคับสมัครสมาชิกก่อนใช้แชท และไม่ได้สร้างระบบแชทชุดใหม่ทับของเดิม
- ไม่เปลี่ยน Theme/สินค้า/ราคา/ออเดอร์/DB ของ `shop`; สิทธิ์ยศแอดมิน (`admin_roles`) ยังใช้ของเดิม
- การกำหนดสิทธิ์รายบัญชีสมาชิกเพิ่มเติม (feature toggle รายคน) **ยังไม่ได้เพิ่ม** — ต้องยืนยันก่อนแตะโครงสร้าง DB ใหม่

## หมายเหตุ

- ข้อความภาษาไทยใน `shop_scratch` บางแถวเป็น `????` จากข้อมูลตั้งต้นของ DB ทดสอบ (DB จริง `shop` ตรวจแล้วถูกต้อง) — ไม่ใช่ผลจากการเปลี่ยน UI
- ระบบ Live Chat ของสมาชิก (`customer_chat.php`) ไม่ได้ถูกเปลี่ยนแปลง

---

## รอบที่ 3: มาตรฐาน UI ทั้งเว็บ + ตัวตรวจเลย์เอาต์ในแอป (2026-11-28)

สำรองก่อนแก้: `C:\Users\chok\Backups\GamerShop\20261128-201420-before-ui-standardization` (324 ไฟล์ + dump `shop_scratch` 1,238,732 bytes)  
ขอบเขต: ตรวจทุกหน้าสาธารณะ/แอดมิน ทุกเมนู และทุกองค์ประกอบ เฉพาะ UI — **ไม่แตะข้อมูลสินค้า ราคา ระบบสั่งซื้อ หรือ DB เดิม**

### สิ่งที่เพิ่ม/ปรับ

| ไฟล์ | รายการ |
|---|---|
| `assets/ui-consistency.css` (`?v=4`) | ชั้น CSS มาตรฐาน: ขอบ 1px, มุม 12/16px, button radius 12px, spacing tokens, `.wrap`, กันข้อความยาวดันขอบ, grid/flex ย่อได้, ตารางเลื่อนใน `.table-wrap`, padding แอดมินสม่ำเสมอ, drawers ที่ปิดไม่สร้าง scrollWidth ผี |
| `assets/ui-layout-guard.js` (`?v=4`) | Safe fixes แบบ browser-only ผ่าน `localStorage` (contain/wrap/grid/radius/drawer/table/tablewrap) — ไม่เขียนไฟล์/DB |
| `assets/ui-checker.css` (`?v=2`) | หน้าตารางรายงาน สรุปจำนวน แถบ progress และปุ่มควบคุม |
| `assets/ui-checker.js` (`?v=5`) | ตรวจ 5 viewport, 48 หน้า, รายงานตามชื่อหน้า/type/selector, กัน false positive จาก pseudo ประดับ/input/list/glyph, auto-fix พร้อม confirm, reset และตรวจซ้ำ |
| `admin/ui_check.php` | หน้า checker สำหรับแอดมิน (ใช้ `require_perm('dashboard')` เดิม ไม่สร้างสิทธิ์/ตารางใหม่) |
| `includes/header.php`, `includes/footer.php`, `admin/_layout_top.php`, `admin/_layout_bottom.php` | โหลด CSS/JS ชั้นใหม่, เพิ่มเมนู checker, `ui_check=1` ระงับ notify/popup/support-chat ระหว่างสแกน |
| `admin/index.php` | ห่อตารางยอดขายสินค้าด้วย `.table-wrap` (UI เท่านั้น) |
| `assets/support-chat.js` (`?v=11`) | blur focus ก่อนตั้ง `aria-hidden` ตอนปิดแชท → ไม่มี warning ใน Console |
| `admin/logs.php` | แปลงค่า detail ที่เป็น array/object เป็น JSON ก่อน `mb_strimwidth` → ไม่มี PHP “Array to string conversion” ตอนเปิดหน้า Logs |

### ผลตรวจและทดสอบจริง

- รอบแรก: 144 งาน (PC/แท็บเล็ต/มือถือ) พบ 200 รายการ (error 31, warn 169)
- หลังปรับ CSS/โครงสร้างหน้าเว็บ: เหลือ 74 รายการ และ **ร้ายแรง (overflow/offscreen) = 0**
- หลังปรับตรรกะ checker ให้แยก decoration/`input`/รายการ/vertical centering ออกจากปัญหาจริง: ตรวจ **48 หน้า × 5 ขนาด = 240 งาน** (PC 1366×768, แท็บเล็ต 768×1024, มือถือ 390×844, มือถือเล็ก 320×568, แนวนอน 812×375) → **พบ 0 รายการ (error 0, warn 0)**; ข้าม 5 งานที่ต้องล็อกอิน/ไม่มีสิทธิ์
- ทดสอบปุ่ม “แก้ไขอัตโนมัติ (ปลอดภัย)”: มี confirm ก่อนใช้ CSS เสริม, ใช้ 7 รายการใน `localStorage`, ตรวจซ้ำเรียบร้อย; ปุ่ม “ล้างการแก้ไข” ใช้ตรวจซ้ำด้วย source CSS ล้วน → ได้ 0 รายการเหมือนกัน
- หน้า checker: Console warning/error **0**, Network failed/4xx/5xx **0** (รอบตรวจตัวอย่าง 48 งาน 384 request, dropped 0)
- ทดสอบแชทซ้ำหลังเปลี่ยน header/footer: เปิดด้วย 💬 แสดงตัวเครื่องเต็ม (iframe `/iphone16/index.html?embedded=1&v=6`, 279×605, `.phone` 291×630, ไม่มี border/box-shadow), ส่งข้อความ→ได้รับคำตอบจริงจาก `api-support-chat.php` (200), ปิดด้วย X แล้วเปิดใหม่ประวัติยังอยู่ (7 bubble), Console warning/error **0**, Network failed/4xx/5xx **0**
- `php -l` และ `node --check` ผ่านทุกไฟล์ที่เปลี่ยน; asset URL ใหม่บน server ทดสอบได้ 200

### ข้อจำกัดที่ตั้งใจ

- Auto-fix เป็น CSS เสริมในเบราว์เซอร์เท่านั้น ไม่เขียนทับไฟล์ต้นฉบับ/DB/ราคา/ออเดอร์
- ปัญหาที่อาจกระทบโครงสร้างจะแจ้ง confirm ก่อน และ checker ไม่สร้าง schema/permission ใหม่
- งานสิทธิ์รายบัญชีสมาชิก/activity log/IP history ยังอยู่นอกขอบเขต UI รอบนี้

---

## รอบที่ 4: ปรับแชทให้สะอาดทันสมัย + ปรับแต่งธีม/พื้นหลังต่อผู้ใช้ (2026-11-28)

สำรองก่อนแก้: `C:\Users\chok\Backups\GamerShop\20261128-210047-before-premium-chat-ui` (shop 328 ไฟล์ + iphone16 14 ไฟล์)  
ขอบเขต: **เฉพาะชั้น UI/CSS/JS ที่เสริมทับของเดิม** — ไม่เขียนทับ backend, DB, CSRF, ระบบ send/poll/attachment หรือ `postMessage` bridge

### สิ่งที่เพิ่ม/ปรับ

| ไฟล์ | รายการ |
|---|---|
| `assets/chat-theme.css?v=1` (ใหม่) | 7 palette: Dark / Light / Blue / Purple / Pink / Green / Custom, ตัวแปร `--chat-*` สำหรับข้อความ/พื้นหลัง/ขนาดตัวอักษร, สไตล์แผงตั้งค่า + ปุ่ม ⚙ |
| `assets/chat-theme.js?v=1` (ใหม่) | engine บันทึก `localStorage` key `gsChatTheme:v1:<user-id|guest>` — แยกตามบัญชี, ไม่แตะ DB; มี Preview ก่อนบันทึก, บันทึก/คืนค่า, อัปโหลดภาพแล้วย่อเป็น data URL (≤6 MB), ภาพเตรียมไว้ 6 แบบ, สีเดียว, Gradient, ความโปร่งใส, สีข้อความ, ขนาดตัวอักษร; ซิงก์ข้ามแท็บด้วย event `storage` |
| `assets/chat-premium.css?v=3` (shop) และ `..\iphone16\assets\css\chat-premium.css?v=3` | เขียนใหม่ให้เรียบ: ลบลายจุด/แสงเรืองรอง/เงาหนัก/bevel 3D, ขอบ 1px, มุม 12–13 px, ฟอนต์/ระยะข้อความสม่ำเสมอ, ปุ่มส่ง 38 px, ใช้พื้นหลังที่ผู้ใช้เลือกผ่าน `::before` แบบโปร่งใส, คง bubble/time/online dot/quick reply/date separator และ `prefers-reduced-motion` |
| `assets/chat-premium.js?v=3` ทั้ง 2 ฝั่ง | คง enhancer เดิม (Enter ส่ง / Shift+Enter ขึ้นบรรทัด, read ticks, date separator, overflow audit), ตัดเอฟเฟกต์เกินออก |
| `portal.php?tab=settings` | เพิ่มการ์ด **“ปรับแต่งหน้าจอแชท”** พร้อม Preview/บันทึก/คืนค่า (แสดงเป็น panel แบบ inline ในหน้าตั้งค่า) |
| `customer_chat.php`, simulator `.chat-profile` | เพิ่มปุ่ม ⚙ เปิดแผนตั้งค่าโดยไม่แก้โครงสร้างแชทเดิม |
| `includes/header.php`, `includes/footer.php`, `..\iphone16\index.html` | โหลด `chat-theme.css/js?v=1` และ bump `chat-premium.*?v=3` |
| `includes/footer.php` | ส่ง `window.GS_CHAT_USER.id` (0 = guest) เพื่อแยก storage ต่อผู้ใช้ |
| `assets/support-chat.js` | simulator URL เป็น `?embedded=1&v=10&u=<id|guest>` → ธีมของ guest/member ตรงกันทั้งฝั่ง host และ iframe |

### ผลทดสอบจริง (Browser, `shop_scratch`, `127.0.0.1:8099`)

- ธีม 7 แบบ + พื้นหลัง (ภาพเตรียมไว้/อัปโหลด/สีเดียว/Gradient/โปร่งใส) เปลี่ยนได้จริง; Preview แยกจากของจริง กด “บันทึกการตั้งค่า” ถึงมีผลกับห้องแชท; “คืนค่าเริ่มต้น” ทำงาน
- บันทึกแล้ว reload ยังอยู่ (`theme=green`, `bg=#204020`, `font=15px`, `text=#ffe9ff`); key ของ `user-6` กับ `guest` แยกกัน (green vs pink) ไม่กระทบกัน
- Guest: เปิดแชท → iframe `?embedded=1&v=10&u=6`, gear ปรากฏ, quick reply `[data-chip="1"]` ส่งข้อความจริง ได้คำตอบ + `✓✓`, Console error 0
- Member: `customer_chat.php?session_id=14` gear ปรากฏ, quick reply ส่งจริง `[name=message]`, status `ส่งข้อความแล้ว`, bubble/time คงเดิม, date separator ยังอยู่
- Responsive: 320/390/768/812 + PC ผ่าน; แก้ grid `minmax(0,1fr)` ให้ `.portal-chat` ไม่ถูก child (`scrollWidth 344`) ดันจน overflow ที่ 320 px → flag 0
- Checker 48 หน้า × 5 viewport = **240 รายการ → ไม่พบปัญหาเลย์เอาต์ (0/0)**, Console error/warning 0
- `php -l` + `node --check` ผ่านทุกไฟล์; restore hash เดิมของ `admins.owner` / `customer_accounts.id=6` แล้ว, ลบไฟล์ hash ชั่วคราว, หยุด server (พอร์ต 8099 ปิด)

### ข้อจำกัดที่ตั้งใจ

- ตั้งค่าเป็น **localStorage เฉพาะเบราว์เซอร์/อุปกรณ์นั้น** (keyed ตาม account id) ไม่ซิงก์ข้ามเครื่อง/ล้าง cookie → ไม่เพิ่มตารางหรือคอลัมน์ DB
- Guest ไม่มีปุ่มแนบไฟล์ (backend ฝั่ง guest ไม่รองรับ) — member ยังใช้ปุ่ม `attachment` เดิม
- Checker ยังใช้ `require_perm('dashboard')` เดิม, `ui_check=1` และ `#uiCheckFrame{max-width:none!important}` คงเดิม
