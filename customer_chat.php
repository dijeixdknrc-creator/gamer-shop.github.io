<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$account = require_customer();
$pdo = db();
$accountId = (int) $account['id'];

function customer_chat_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$api = (string) ($_GET['api'] ?? '');
if ($api === 'unsend') {
    if (!is_post()) customer_chat_json(['ok'=>false,'error'=>'method'], 405);
    csrf_verify();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $sessionId = max(0, (int) ($_POST['session_id'] ?? 0));
    $msgId = max(0, (int) ($_POST['message_id'] ?? 0));
    $st = $pdo->prepare('SELECT m.id, m.sender_type, m.metadata_json
                         FROM support_messages m
                         JOIN support_sessions s ON s.id = m.session_id
                         WHERE m.id = ? AND m.session_id = ? AND s.customer_account_id = ? LIMIT 1');
    $st->execute([$msgId, $sessionId, $accountId]);
    $row = $st->fetch();
    if (!$row || (string) $row['sender_type'] !== 'customer') {
        customer_chat_json(['ok'=>false,'error'=>'forbidden'], 403);
    }
    $oldMeta = json_decode((string) ($row['metadata_json'] ?? ''), true);
    if (is_array($oldMeta) && preg_match('#^uploads/support/([a-f0-9]{32}\.(jpg|png|webp))$#', (string) ($oldMeta['attachment'] ?? ''), $am)) {
        @unlink(rtrim(str_replace('\\', '/', UPLOAD_ROOT), '/') . '/support/' . $am[1]);
    }
    $newMeta = json_encode(['unsent' => true, 'unsent_by' => 'customer', 'unsent_at' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $pdo->prepare('UPDATE support_messages SET message = "", metadata_json = ? WHERE id = ? AND session_id = ?')
        ->execute([$newMeta, $msgId, $sessionId]);
    customer_chat_json(['ok'=>true,'message_id'=>$msgId]);
}

if ($api === 'poll') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $sessionId = max(0, (int) ($_GET['session_id'] ?? 0));
    $since = max(0, (int) ($_GET['since'] ?? 0));
    $st = $pdo->prepare('SELECT id,status FROM support_sessions WHERE id=? AND customer_account_id=? LIMIT 1');
    $st->execute([$sessionId, $accountId]);
    $session = $st->fetch();
    if (!$session) customer_chat_json(['ok'=>false,'error'=>'conversation'], 404);
    $pdo->prepare('UPDATE support_messages SET customer_read_at=NOW() WHERE session_id=? AND sender_type IN ("admin","assistant","system") AND customer_read_at IS NULL')
        ->execute([$sessionId]);
    $st = $pdo->prepare('SELECT id,sender_type,message,metadata_json,created_at,
                                CASE WHEN sender_type="customer" THEN admin_read_at ELSE customer_read_at END AS read_at
                         FROM support_messages
                         WHERE session_id=? AND id>? ORDER BY id ASC LIMIT 100');
    $st->execute([$sessionId, $since]);
    $uSt = $pdo->prepare('SELECT id FROM support_messages WHERE session_id=? AND metadata_json LIKE \'%"unsent":true%\' ORDER BY id DESC LIMIT 100');
    $uSt->execute([$sessionId]);
    $unsentIds = array_map('intval', $uSt->fetchAll(PDO::FETCH_COLUMN));
    header('Cache-Control: no-store, max-age=0');
    customer_chat_json(['ok'=>true,'status'=>$session['status'],'messages'=>$st->fetchAll(),'unsent_ids'=>$unsentIds]);
}

if ($api === 'new') {
    if (!is_post()) customer_chat_json(['ok'=>false,'error'=>'method'], 405);
    csrf_verify();
    $rate = $pdo->prepare('SELECT COUNT(*) FROM support_sessions WHERE customer_account_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)');
    $rate->execute([$accountId]);
    if ((int)$rate->fetchColumn() >= 5) {
        flash('error','เริ่มบทสนทนาใหม่ได้ไม่เกิน 5 ครั้งต่อชั่วโมง กรุณาใช้แชทเดิมหรือลองภายหลัง');
        redirect(BASE_URL . '/customer_chat.php');
    }
    $orderId = max(0, (int) ($_POST['order_id'] ?? 0));
    if ($orderId > 0) {
        $st = $pdo->prepare('SELECT o.id,o.order_no FROM orders o JOIN customer_order_links l ON l.order_id=o.id
                             WHERE o.id=? AND l.account_id=? LIMIT 1');
        $st->execute([$orderId, $accountId]);
        $order = $st->fetch();
        if (!$order) customer_chat_json(['ok'=>false,'error'=>'order'], 404);
    }
    $key = bin2hex(random_bytes(16));
    $st = $pdo->prepare('INSERT INTO support_sessions (public_key,customer_account_id,visitor_name,visitor_phone,order_id,context_json,status,last_message_at)
                         VALUES (?,?,?,?,?,?,"open",NOW())');
    $st->execute([
        $key, $accountId, $account['display_name'], $account['phone'] ?: null,
        $orderId ?: null, json_encode(['source'=>'customer_portal'], JSON_UNESCAPED_UNICODE),
    ]);
    $sessionId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO support_messages (session_id,sender_type,message,intent,confidence)
                   VALUES (?,"system",?,"member_chat",1)')
        ->execute([$sessionId, $orderId > 0 ? 'เริ่มบทสนทนาเกี่ยวกับออเดอร์ ' . (string) $order['order_no'] : 'เริ่มบทสนทนาจากบัญชีสมาชิก']);
    customer_activity_log($accountId, 'chat_start', 'เริ่มบทสนทนากับเจ้าหน้าที่');
    redirect(BASE_URL . '/customer_chat.php?session_id=' . $sessionId);
}

if ($api === 'send') {
    if (!is_post()) customer_chat_json(['ok'=>false,'error'=>'method'], 405);
    csrf_verify();
    $sessionId = max(0, (int) ($_POST['session_id'] ?? 0));
    $text = trim((string) ($_POST['message'] ?? ''));
    if (mb_strlen($text) > 4000) customer_chat_json(['ok'=>false,'error'=>'too_long'], 422);
    $st = $pdo->prepare('SELECT id,status FROM support_sessions WHERE id=? AND customer_account_id=? LIMIT 1');
    $st->execute([$sessionId, $accountId]);
    $session = $st->fetch();
    if (!$session) customer_chat_json(['ok'=>false,'error'=>'conversation'], 404);
    if ($session['status'] === 'closed') customer_chat_json(['ok'=>false,'error'=>'closed'], 409);
    $rate = $pdo->prepare('SELECT COUNT(*) FROM support_messages m JOIN support_sessions s ON s.id=m.session_id
                           WHERE s.customer_account_id=? AND m.sender_type="customer" AND m.created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE)');
    $rate->execute([$accountId]);
    if ((int)$rate->fetchColumn() >= 12) customer_chat_json(['ok'=>false,'error'=>'rate'], 429);

    $metadata = null;
    if (isset($_FILES['attachment']) && (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['attachment'];
        if ((int) $file['error'] !== UPLOAD_ERR_OK || (int) $file['size'] > 5 * 1024 * 1024) {
            customer_chat_json(['ok'=>false,'error'=>'attachment_size'], 422);
        }
        if (!class_exists('finfo')) customer_chat_json(['ok'=>false,'error'=>'attachment_unavailable'], 503);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file((string) $file['tmp_name']);
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!isset($extensions[$mime]) || @getimagesize((string) $file['tmp_name']) === false) {
            customer_chat_json(['ok'=>false,'error'=>'attachment_type'], 422);
        }
        $uploadDir = UPLOAD_ROOT . '/support';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            customer_chat_json(['ok'=>false,'error'=>'attachment_storage'], 500);
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file((string) $file['tmp_name'], $uploadDir . '/' . $filename)) {
            customer_chat_json(['ok'=>false,'error'=>'attachment_storage'], 500);
        }
        $metadata = json_encode(['attachment'=>'uploads/support/' . $filename,'mime'=>$mime], JSON_UNESCAPED_SLASHES);
    }
    if ($text === '' && $metadata === null) customer_chat_json(['ok'=>false,'error'=>'empty'], 422);
    $st = $pdo->prepare('INSERT INTO support_messages (session_id,sender_type,message,intent,confidence,metadata_json)
                         VALUES (?,"customer",?,"member_chat",1,?)');
    $st->execute([$sessionId, $text, $metadata]);
    $messageId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE support_sessions SET status="awaiting_admin",last_message_at=NOW(),updated_at=NOW() WHERE id=?')
        ->execute([$sessionId]);
    notify_push('chat_waiting', 0, 'CHAT-' . $sessionId, '💬 ข้อความแชทใหม่จาก ' . (string) ($account['display_name'] ?? 'ลูกค้า'), [
        'session_id' => $sessionId,
        'customer'   => (string) ($account['display_name'] ?? 'ลูกค้า'),
        'preview'    => mb_substr($text !== '' ? $text : '[แนบรูปภาพ]', 0, 120),
    ]);
    customer_activity_log($accountId, 'chat_message', 'ส่งข้อความถึงเจ้าหน้าที่');
    customer_chat_json(['ok'=>true,'id'=>$messageId,'message'=>$text,'metadata_json'=>$metadata,'created_at'=>date('Y-m-d H:i:s')]);
}

$sessionId = max(0, (int) ($_GET['session_id'] ?? 0));
$selected = null;
if ($sessionId > 0) {
    $st = $pdo->prepare('SELECT id,order_id,status,created_at FROM support_sessions WHERE id=? AND customer_account_id=? LIMIT 1');
    $st->execute([$sessionId, $accountId]);
    $selected = $st->fetch() ?: null;
    if (!$selected) {
        http_response_code(404);
        $sessionId = 0;
    }
}
$sessionsSt = $pdo->prepare('SELECT id,order_id,status,last_message_at,created_at FROM support_sessions
                             WHERE customer_account_id=? ORDER BY COALESCE(last_message_at,created_at) DESC LIMIT 30');
$sessionsSt->execute([$accountId]);
$sessions = $sessionsSt->fetchAll();
$orderNo = '';
if ($selected && $selected['order_id']) {
    $st = $pdo->prepare('SELECT order_no FROM orders WHERE id=? LIMIT 1');
    $st->execute([(int) $selected['order_id']]);
    $orderNo = (string) ($st->fetchColumn() ?: '');
}

$pageTitle = 'แชทกับเจ้าหน้าที่ - ' . site_name();
$robots = 'noindex,nofollow';
require __DIR__ . '/includes/header.php';
?>
<section class="portal-page wrap">
  <div class="portal-shell">
    <aside class="portal-sidebar">
      <div class="portal-user">
        <span class="portal-avatar" data-gs-avatar-slot="1" data-gs-initial="<?= e(mb_strtoupper(mb_substr((string)$account['display_name'],0,1))) ?>"><?= customer_avatar_inner($account) ?></span>
        <span class="portal-user-meta"><strong><?= e($account['display_name']) ?></strong><small>@<?= e($account['username']) ?></small></span>
      </div>
      <nav class="portal-nav" aria-label="เมนูบัญชีลูกค้า">
        <a href="<?= BASE_URL ?>/portal.php?tab=overview"><span class="pnav-ico" aria-hidden="true">🏠</span>ภาพรวม</a>
        <a href="<?= BASE_URL ?>/portal.php?tab=orders"><span class="pnav-ico" aria-hidden="true">🧾</span>ออเดอร์</a>
        <a href="<?= BASE_URL ?>/portal.php?tab=refunds"><span class="pnav-ico" aria-hidden="true">↩️</span>คำขอคืนเงิน</a>
        <a class="is-active" href="<?= BASE_URL ?>/portal.php?tab=chat"><span class="pnav-ico" aria-hidden="true">💬</span>แชทกับร้าน</a>
        <a href="<?= BASE_URL ?>/portal.php?tab=notifications"><span class="pnav-ico" aria-hidden="true">🔔</span>แจ้งเตือน</a>
        <a href="<?= BASE_URL ?>/portal.php?tab=profile"><span class="pnav-ico" aria-hidden="true">👤</span>โปรไฟล์</a>
        <a href="<?= BASE_URL ?>/portal.php?tab=security"><span class="pnav-ico" aria-hidden="true">🔒</span>ความปลอดภัย</a>
        <a href="<?= BASE_URL ?>/portal.php?tab=settings"><span class="pnav-ico" aria-hidden="true">⚙️</span>ตั้งค่า</a>
      </nav>
    </aside>
    <div class="portal-content">
      <div class="portal-head">
        <div>
          <h1>💬 แชทกับเจ้าหน้าที่</h1>
          <p><?= $orderNo !== '' ? 'เกี่ยวกับออเดอร์ ' . e($orderNo) : 'บทสนทนาส่วนตัวของบัญชีนี้' ?></p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/portal.php?tab=chat">← กลับบัญชี</a>
      </div>
      <?php if (!$selected): ?>
        <div class="portal-card"><h2>เริ่มบทสนทนาใหม่</h2><p class="muted small">ข้อความและไฟล์ภาพจะถูกเก็บไว้ในระบบเพื่อให้เจ้าหน้าที่ตอบภายหลัง</p>
          <form method="post" action="<?= BASE_URL ?>/customer_chat.php?api=new" class="portal-fields"><?= csrf_field() ?><label class="f-label">เชื่อมกับออเดอร์ (ไม่บังคับ)<select name="order_id"><option value="0">สอบถามทั่วไป</option><?php $ownedOrders=$pdo->prepare('SELECT o.id,o.order_no FROM orders o JOIN customer_order_links l ON l.order_id=o.id WHERE l.account_id=? ORDER BY o.id DESC LIMIT 100');$ownedOrders->execute([$accountId]);foreach($ownedOrders as $_o):?><option value="<?= (int)$_o['id'] ?>" <?= (int)($_GET['order_id']??0)===(int)$_o['id']?'selected':'' ?>><?= e($_o['order_no']) ?></option><?php endforeach; ?></select></label><div class="full"><button class="btn btn-primary" type="submit">เริ่มแชท</button></div></form>
        </div>
        <?php if($sessions):?><div class="portal-card"><h2>ประวัติการสนทนา</h2><div class="portal-session-list"><?php foreach($sessions as $s):?><a href="<?= BASE_URL ?>/customer_chat.php?session_id=<?= (int)$s['id'] ?>">แชท #<?= (int)$s['id'] ?> · <?= e($s['status']) ?></a><?php endforeach;?></div></div><?php endif;?>
      <?php else: ?>
        <div class="portal-session-list"><?php foreach($sessions as $s):?><a class="<?= (int)$s['id']===$sessionId?'is-active':'' ?>" href="<?= BASE_URL ?>/customer_chat.php?session_id=<?= (int)$s['id'] ?>">แชท #<?= (int)$s['id'] ?> · <?= e($s['status']) ?></a><?php endforeach;?></div>
        <div class="portal-chat" data-session-id="<?= $sessionId ?>" data-base="<?= e(BASE_URL) ?>" data-csrf="<?= e(csrf_token()) ?>">
          <div class="portal-chat-header">
            <span class="portal-chat-logo" aria-hidden="true">GS</span>
            <span class="portal-chat-heading"><strong><?= e(site_name()) ?></strong><small><i class="portal-chat-online" aria-hidden="true"></i>ออนไลน์ · ตอบกลับโดยเจ้าหน้าที่</small></span>
            <span class="portal-chat-session">แชท #<?= (int) $sessionId ?></span>
          </div>
          <div class="portal-chat-messages" id="customerChatMessages" aria-live="polite"><div class="portal-empty">กำลังโหลดข้อความ...</div></div>
          <?php if ($selected['status'] === 'closed'): ?><div class="portal-chat-form"><p class="muted small">บทสนทนานี้ปิดแล้ว เริ่มแชทใหม่ได้จากหน้าแชท</p></div><?php else: ?>
          <div class="portal-chat-quick" aria-label="คำถามยอดนิยม">
            <button type="button" data-quick="เช็กออเดอร์ให้หน่อย">เช็กออเดอร์</button>
            <button type="button" data-quick="สั่งซื้อยังไง">วิธีสั่งซื้อ</button>
            <button type="button" data-quick="จ่ายแล้วทำไงต่อ">การชำระเงิน</button>
            <button type="button" data-quick="ขอคุยกับแอดมิน">คุยกับแอดมิน</button>
          </div>
          <form class="portal-chat-form" id="customerChatForm" enctype="multipart/form-data">
            <input type="hidden" name="session_id" value="<?= $sessionId ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <textarea name="message" maxlength="4000" rows="1" placeholder="พิมพ์ข้อความ..." aria-label="ข้อความ"></textarea>
            <label class="btn btn-sm" title="แนบรูปภาพ" aria-label="แนบรูปภาพ"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><input type="file" name="attachment" accept="image/jpeg,image/png,image/webp" hidden></label>
            <button class="btn btn-primary" type="submit" aria-label="ส่งข้อความ"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.2 20.4l17.9-7.6a1 1 0 000-1.8L3.2 3.4a1 1 0 00-1.3 1.3l2.7 6.1 9.2 1.2-9.2 1.2-2.7 6.1a1 1 0 001.3 1.1z"/></svg><span>ส่ง</span></button>
          </form>
          <p class="small muted" id="chatStatus" role="status" style="padding:0 12px 10px">แนบได้เฉพาะ PNG, JPG หรือ WEBP ขนาดไม่เกิน 5 MB</p>
          <?php endif; ?>
        </div>
        <?php if ($selected['status'] !== 'closed'): ?><script>
        (function(){
          var box=document.querySelector('.portal-chat'), list=document.getElementById('customerChatMessages');
          var form=document.getElementById('customerChatForm'), status=document.getElementById('chatStatus');
          var id=box?box.getAttribute('data-session-id'):'', base=box?box.getAttribute('data-base'):'', csrf=box?box.getAttribute('data-csrf'):'', last=0, timer=null, busy=false, polling=false, initialized=false;
          var renderedIds = new Set();
          var lastSentText = '';
          var lastSentAt = 0;
          function markUnsent(mid){
            var el=list.querySelector('[data-msg-id="'+mid+'"]');
            if(!el)return;
            var body=el.querySelector('.pm-body');
            if(body)body.innerHTML='<em style="opacity:.7">🚫 ข้อความถูกยกเลิกแล้ว</em>';
            var ub=el.querySelector('[data-unsend-id]');
            if(ub)ub.remove();
          }
          function render(m){
            var mid = parseInt(m.id,10)||0;
            if (mid && renderedIds.has(mid)) return;
            var metaObj=null, isUnsent=false;
            if(m.metadata_json){try{metaObj=typeof m.metadata_json==='string'?JSON.parse(m.metadata_json):m.metadata_json;if(metaObj&&metaObj.unsent)isUnsent=true;}catch(e){}}
            var row=document.createElement('div'); row.className='portal-message'+(m.sender_type==='customer'?' is-mine':'');
            if(mid) row.setAttribute('data-msg-id', String(mid));
            var label=document.createElement('strong'); label.textContent=m.sender_type==='customer'?'คุณ':(m.sender_type==='admin'?'เจ้าหน้าที่':(m.sender_type==='assistant'?'ผู้ช่วย':'ระบบ')); row.appendChild(label);
            var body=document.createElement('div'); body.className='pm-body';
            if(isUnsent){
              body.innerHTML='<em style="opacity:.7">🚫 ข้อความถูกยกเลิกแล้ว</em>';
            }else{
              if(m.message){var text=document.createElement('div');text.textContent=m.message;body.appendChild(text);}
              if(metaObj&&metaObj.attachment&&/^uploads\/support\/[a-f0-9]{32}\.(jpg|png|webp)$/.test(metaObj.attachment)){var a=document.createElement('a');a.href=base+'/'+metaObj.attachment;a.target='_blank';a.rel='noopener';a.textContent='เปิดไฟล์แนบ';body.appendChild(a);}
            }
            row.appendChild(body);
            var foot=document.createElement('div');foot.style.cssText='display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:4px';
            var time=document.createElement('small');time.textContent=(m.created_at||'')+(!isUnsent&&m.sender_type==='customer'&&m.read_at?' · อ่านแล้ว':'');foot.appendChild(time);
            if(!isUnsent&&m.sender_type==='customer'&&mid){
              var ub=document.createElement('button');ub.type='button';ub.setAttribute('data-unsend-id',String(mid));ub.style.cssText='border:0;background:transparent;color:inherit;opacity:.8;font-size:.72rem;font-weight:700;cursor:pointer;padding:1px 6px;text-decoration:underline';ub.textContent='ยกเลิกข้อความ';foot.appendChild(ub);
            }
            row.appendChild(foot);list.appendChild(row);list.scrollTop=list.scrollHeight;
            if (mid) renderedIds.add(mid);
          }
          list.addEventListener('click',function(ev){
            var btn=ev.target&&ev.target.closest?ev.target.closest('[data-unsend-id]'):null;
            if(!btn)return;
            var mid=parseInt(btn.getAttribute('data-unsend-id')||'0',10);
            if(!mid||!confirm('ต้องการยกเลิกข้อความนี้ใช่ไหม?'))return;
            btn.disabled=true;btn.textContent='กำลังยกเลิก...';
            var fd=new FormData();fd.set('csrf',csrf);fd.set('session_id',String(id));fd.set('message_id',String(mid));
            fetch(base+'/customer_chat.php?api=unsend',{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();}).then(function(d){if(d&&d.ok){markUnsent(mid);}else{btn.disabled=false;btn.textContent='ยกเลิกข้อความ';}}).catch(function(){btn.disabled=false;btn.textContent='ยกเลิกข้อความ';});
          });
          function poll(){
            if(document.hidden||busy||polling)return;
            polling=true;
            fetch(base+'/customer_chat.php?api=poll&session_id='+encodeURIComponent(id)+'&since='+last,{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){if(!d.ok)return;if(!initialized){list.innerHTML='';initialized=true;}if(Array.isArray(d.unsent_ids)){d.unsent_ids.forEach(function(uid){markUnsent(uid);});}d.messages.forEach(function(m){var mid=parseInt(m.id,10)||0;if(mid>last){last=mid;render(m);}});}).catch(function(){}).finally(function(){polling=false;});
          }
          if(form){
            form.addEventListener('submit',function(ev){ev.preventDefault();if(busy)return;
              var now = Date.now();
              var textarea = form.querySelector('[name="message"]');
              var text = (textarea.value || '').trim();
              if (text === lastSentText && now - lastSentAt < 2000) { busy=false; return; }
              lastSentText = text;
              lastSentAt = now;
              busy=true;var button=form.querySelector('button[type="submit"]');button.disabled=true;status.textContent='กำลังส่ง...';var data=new FormData(form);data.set('csrf',csrf);
              fetch(base+'/customer_chat.php?api=send',{method:'POST',credentials:'same-origin',body:data}).then(function(r){return r.json();}).then(function(d){if(!d.ok){status.textContent=d.error==='closed'?'บทสนทนานี้ปิดแล้ว กรุณาเริ่มแชทใหม่':(d.error==='attachment_type'?'ชนิดไฟล์ไม่รองรับ':(d.error==='attachment_size'?'ไฟล์ใหญ่เกิน 5 MB':(d.error==='rate'?'ส่งข้อความถี่เกินไป กรุณารอสักครู่':(d.error==='attachment_unavailable'?'ระบบแนบไฟล์ยังไม่พร้อมใช้งาน':'ส่งข้อความไม่สำเร็จ กรุณาลองอีกครั้ง'))));return;}textarea.value='';form.querySelector('[name="attachment"]').value='';status.textContent='ส่งข้อความแล้ว';poll();}).catch(function(){status.textContent='เชื่อมต่อไม่ได้ กรุณาลองอีกครั้ง';}).finally(function(){busy=false;button.disabled=false;});
            });
            form.querySelector('[name="attachment"]').addEventListener('change',function(){var file=this.files&&this.files[0];if(file&&file.size>5*1024*1024){this.value='';status.textContent='ไฟล์ใหญ่เกิน 5 MB';}else if(file){status.textContent='เลือกไฟล์ '+file.name;}});
          }
          poll();timer=window.setInterval(poll,1000);document.addEventListener('visibilitychange',poll);window.addEventListener('pagehide',function(){if(timer)clearInterval(timer);});
        })();
        </script><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</section>
<nav class="portal-mobile-nav" aria-label="เมนูบัญชีลูกค้าบนมือถือ">
  <a href="<?= BASE_URL ?>/portal.php?tab=overview"><span aria-hidden="true"><?= ui_icon('home', 19) ?></span>ภาพรวม</a>
  <a href="<?= BASE_URL ?>/portal.php?tab=orders"><span aria-hidden="true"><?= ui_icon('orders', 19) ?></span>ออเดอร์</a>
  <a class="is-active" href="<?= BASE_URL ?>/portal.php?tab=chat"><span aria-hidden="true"><?= ui_icon('chat', 19) ?></span>แชท</a>
  <a href="<?= BASE_URL ?>/portal.php?tab=notifications"><span aria-hidden="true"><?= ui_icon('bell', 19) ?></span>แจ้งเตือน</a>
  <a href="<?= BASE_URL ?>/portal.php?tab=profile"><span aria-hidden="true"><?= ui_icon('user', 19) ?></span>โปรไฟล์</a>
</nav>
<?php require __DIR__ . '/includes/footer.php'; ?>

