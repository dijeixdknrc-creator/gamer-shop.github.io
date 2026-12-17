<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'ศูนย์ช่วยเหลือลูกค้า - ' . site_name();
$metaTitle = 'ศูนย์ช่วยเหลือลูกค้า - ' . site_name();
$metaDesc = 'ติดตามคำสั่งซื้อ วิธีใช้งาน ช่องทางติดต่อแอดมิน และคำถามที่พบบ่อย';
$canonical = BASE_URL . '/support.php';
$robots = 'index,follow';

$line = trim((string) setting('contact_line', ''));
$lineUrl = $line !== '' ? 'https://line.me/ti/p/~' . str_replace('@', '', $line) : '';
$phone = trim((string) setting('contact_phone', ''));
$email = trim((string) setting('contact_email', ''));
$facebook = trim((string) setting('facebook', ''));

$faqs = [
    ['สั่งสินค้าอย่างไร?', 'เลือกสินค้าหรือแพ็กเกจ กดเพิ่มลงตะกร้า แล้วกดสั่งซื้อ กรอกเบอร์โทรและข้อมูลผู้รับ จากนั้นเลือกวิธีชำระเงิน ระบบจะออกเลขคำสั่งซื้อ (ORD-...) ให้ทันที'],
    ['ชำระเงินแล้วต้องทำอะไรต่อ?', 'โอนเงินเข้าบัญชีร้านค้าหรือสแกน QR แล้วแนบสลิปในหน้าติดตามคำสั่งซื้อ หรือส่งสลิปให้แอดมินทาง LINE เมื่อแอดมินตรวจสอบยอดแล้วจะดำเนินการเติมให้ทันที'],
    ['ติดตามสถานะออเดอร์ได้ที่ไหน?', 'เมนู "ติดตามคำสั่งซื้อ" กรอกเลขคำสั่งซื้อและเบอร์โทร จะเห็นสถานะทุกขั้นตอน ตั้งแต่รอชำระเงิน จนถึงเสร็จสิ้น พร้อมสลิปที่แนบไว้'],
    ['เติมเกมใช้เวลานานแค่ไหน?', 'โดยทั่วไปดำเนินการภายในไม่กี่นาทีหลังยืนยันชำระเงิน ช่วงที่มีคิวมากอาจช้ากว่าปกติ แอดมินจะติดต่อกลับทางเบอร์โทรที่แจ้งไว้หากมีปัญหา'],
    ['ใช้คูปองส่วนลดอย่างไร?', 'กรอกรหัสคูปองในขั้นตอนสั่งซื้อ ส่วนลดจะถูกหักจากยอดรวมทันที ดูคูปองที่ใช้ได้และประวัติการใช้ได้ในเมนู "บัญชีของฉัน"'],
    ['สั่งผิดแพ็กเกจต้องทำอย่างไร?', 'หากยังไม่ได้ชำระเงิน ให้ติดต่อแอดมินทันทีเพื่อแก้ไขหรือยกเลิกออเดอร์ หากชำระเงินแล้วแอดมินจะช่วยเหลือเป็นรายกรณีทาง LINE หรือโทรศัพท์'],
];

$faqSt = db()->prepare("SELECT content FROM website_pages WHERE slug = 'faq' AND status = 'published' AND deleted_at IS NULL");
$faqSt->execute();
$faqPageContent = (string) ($faqSt->fetch()['content'] ?? '');

require __DIR__ . '/includes/header.php';
?>
<section class="section tight">
  <div class="wrap">
    <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a><span>/</span><strong>ศูนย์ช่วยเหลือ</strong></div>
    <div class="section-head">
      <h2>🎧 ศูนย์ช่วยเหลือลูกค้า</h2>
      <p>ติดต่อแอดมิน ติดตามออเดอร์ และคำตอบสำหรับคำถามที่พบบ่อย</p>
    </div>

    <div class="sup-channels">
      <?php if ($lineUrl !== ''): ?>
      <a class="sup-channel" href="<?= e($lineUrl) ?>" target="_blank" rel="noopener">
        <span class="sc-ico">💬</span>
        <span><strong>LINE แอดมิน</strong><span class="sc-val"><?= e($line) ?></span></span>
      </a>
      <?php endif; ?>
      <?php if ($phone !== ''): ?>
      <a class="sup-channel" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>">
        <span class="sc-ico">📞</span>
        <span><strong>โทรศัพท์</strong><span class="sc-val"><?= e($phone) ?></span></span>
      </a>
      <?php endif; ?>
      <?php if ($email !== ''): ?>
      <a class="sup-channel" href="mailto:<?= e($email) ?>">
        <span class="sc-ico">✉️</span>
        <span><strong>อีเมล</strong><span class="sc-val"><?= e($email) ?></span></span>
      </a>
      <?php endif; ?>
      <?php if ($facebook !== ''): ?>
      <a class="sup-channel" href="<?= e($facebook) ?>" target="_blank" rel="noopener">
        <span class="sc-ico">📘</span>
        <span><strong>Facebook</strong><span class="sc-val">เพจ GamerShop</span></span>
      </a>
      <?php endif; ?>
    </div>

    <div class="sup-grid" style="margin-bottom:26px">
      <a class="sup-card" href="<?= BASE_URL ?>/track.php">
        <span class="sup-ico">🔎</span>
        <strong>ติดตามคำสั่งซื้อ</strong>
        <span class="small muted">เช็กสถานะและสลิปด้วยเลขคำสั่งซื้อ</span>
      </a>
      <a class="sup-card" href="<?= BASE_URL ?>/page.php?slug=how-to">
        <span class="sup-ico">📘</span>
        <strong>วิธีใช้งาน</strong>
        <span class="small muted">ขั้นตอนสั่งสินค้า ชำระเงิน แนบสลิป</span>
      </a>
      <a class="sup-card" href="<?= BASE_URL ?>/account.php">
        <span class="sup-ico">👤</span>
        <strong>บัญชีของฉัน</strong>
        <span class="small muted">ประวัติออเดอร์และคูปองของคุณ</span>
      </a>
    </div>

    <div class="section-head"><h2>❓ คำถามที่พบบ่อย</h2></div>
    <?php if (trim($faqPageContent) !== ''): ?>
    <div class="page-content"><?= $faqPageContent ?></div>
    <?php else: ?>
    <?php foreach ($faqs as $f): ?>
    <details class="faq-item">
      <summary><?= e($f[0]) ?></summary>
      <p><?= e($f[1]) ?></p>
    </details>
    <?php endforeach; ?>
    <?php endif; ?>

    <div class="empty-box" style="margin-top:22px">
      <h2>ปัญหาที่พบบ่อยและวิธีแก้</h2>
      <p class="muted">แนบสลิปไม่ขึ้น → ตรวจสอบขนาดไฟล์ไม่เกินที่กำหนด และใช้เป็นไฟล์ JPG/PNG<br>
      ค้นหาออเดอร์ไม่เจอ → ตรวจเลขคำสั่งซื้อและเบอร์โทรให้ตรงตอนสั่ง (ดูได้ใน SMS/LINE ที่แจ้งไว้)<br>
      สถานะค้างรอนาน → ส่งเลขคำสั่งซื้อให้แอดมินทาง LINE เพื่อตรวจสอบคิวได้ทันที</p>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
