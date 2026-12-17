$path = 'C:/xampp/htdocs/shop/customer_chat.php'
$content = Get-Content -Path $path -Encoding UTF8 -Raw

# 1. เพิ่ม renderedIds และ lastSentText/lastSentAt หลังตัวแปร session
$old1 = 'var id=box?box.getAttribute(''data-session-id'':'''', base=box?box.getAttribute(''data-base'':'''', csrf=box?box.getAttribute(''data-csrf'':'''', last=0, timer=null, busy=false, polling=false, initialized=false;'
$new1 = 'var id=box?box.getAttribute(''data-session-id'':'''', base=box?box.getAttribute(''data-base'':'''', csrf=box?box.getAttribute(''data-csrf'':'''', last=0, timer=null, busy=false, polling=false, initialized=false;
          var renderedIds = new Set();
          var lastSentText = '''';
          var lastSentAt = 0;'
$content = $content -replace [regex]::escape($old1), $new1

# 2. แก้ function render: เพิ่ม dedup check
$old2 = 'function render(m){
            var row=document.createElement(''div''); row.className=''portal-message''+(m.sender_type===''customer''?'' is-mine'':'''');'
$new2 = 'function render(m){
            var mid = parseInt(m.id,10)||0;
            if (mid && renderedIds.has(mid)) return;
            var row=document.createElement(''div''); row.className=''portal-message''+(m.sender_type===''customer''?'' is-mine'':'''');'
$content = $content -replace [regex]::escape($old2), $new2

# 3. เพิ่ม renderedIds.add(mid) ก่อน } ปิดของ render
$old3 = 'list.appendChild(row);list.scrollTop=list.scrollHeight;
          }'
$new3 = 'list.appendChild(row);list.scrollTop=list.scrollHeight;
            if (mid) renderedIds.add(mid);
          }'
$content = $content -replace [regex]::escape($old3), $new3

# 4. เอา last=0;list.innerHTML='';initialized=true; ออกจาก form submit
$old4 = 'status.textContent=''ส่งข้อความแล้ว'';last=0;list.innerHTML='''';initialized=true;poll();'
$new4 = 'status.textContent=''ส่งข้อความแล้ว'';poll();'
$content = $content -replace [regex]::escape($old4), $new4

# 5. เพิ่ม double-click prevention ใน form submit
$old5 = 'form.addEventListener(''submit'',function(ev){ev.preventDefault();if(busy)return;busy=true;var button=form.querySelector(''button[type="submit"]'');button.disabled=true;status.textContent=''กำลังส่ง...'';var data=new FormData(form);data.set(''csrf'',csrf);'
$new5 = 'form.addEventListener(''submit'',function(ev){ev.preventDefault();if(busy)return;
              var now = Date.now();
              var textarea = form.querySelector(''[name="message"]'');
              var text = (textarea.value || '''').trim();
              if (text === lastSentText && now - lastSentAt < 2000) { busy=false; return; }
              lastSentText = text;
              lastSentAt = now;
              busy=true;var button=form.querySelector(''button[type="submit"]'');button.disabled=true;status.textContent=''กำลังส่ง...'';var data=new FormData(form);data.set(''csrf'',csrf);'
$content = $content -replace [regex]::escape($old5), $new5

# 6. เปลี่ยน form.querySelector('[name="message"]').value='' ให้ใช้ textarea ตัวแปร
$old6 = '}form.querySelector(''[name="message"]'').value='''';form.querySelector(''[name="attachment"]'').value='''';status.textContent=''ส่งข้อความแล้ว'';poll();'
$new6 = '}textarea.value='''';form.querySelector(''[name="attachment"]'').value='''';status.textContent=''ส่งข้อความแล้ว'';poll();'
$content = $content -replace [regex]::escape($old6), $new6

Set-Content -Path $path -Value $content -Encoding UTF8
Write-Host 'customer_chat.php แก้ไขเรียบร้อย'