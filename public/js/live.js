(() => {
    const paths = ['/academic/attendance','/academic/history','/enrollment/requests','/courses',
        '/notifications','/finance','/transfers','/backups','/leaves'];
    const page = document.querySelector('#live-content');
    const chip = document.querySelector('header a[href="/notifications"]');
    if (!page || !chip) return;
    let busy=false, edited=false;
    page.addEventListener('input',()=>edited=true);
    page.addEventListener('change',()=>edited=true);
    const idle=()=> !edited && !page.contains(document.activeElement) && !document.querySelector('dialog[open]') && !page.querySelector('details[open]');
    async function refresh() {
        if (busy || document.hidden) return;
        busy=true;
        try {
            const res=await fetch('/live',{cache:'no-store',headers:{Accept:'application/json'}});
            if (!res.ok || res.redirected) return;
            const state=await res.json();
            if (state.user!==page.dataset.user) return;
            const changed=Number(chip.querySelector('span')?.textContent || 0)!==state.unread;
            if (changed) {
                chip.textContent='Thông báo ';
                if (state.unread) {
                    const tag=document.createElement('span');
                    tag.className='badge warn';
                    tag.textContent=state.unread;
                    chip.append(tag);
                }
            }
            if (!paths.includes(location.pathname) || !idle()) return;
            const html=await fetch(location.href,{cache:'no-store'});
            if (!html.ok || html.redirected) return;
            const doc=new DOMParser().parseFromString(await html.text(),'text/html');
            const next=doc.querySelector('#live-content');
            if (!idle() || !next || next.dataset.user!==page.dataset.user) return;
            for (const container of [page,next]) {
                container.querySelectorAll('dialog,script').forEach(el=>{
                    if (container===page) page.after(el);
                    else el.remove();
                });
            }
            if (page.innerHTML!==next.innerHTML) page.replaceChildren(...next.childNodes);
            const inbox=doc.querySelector('.side-inbox');
            if (inbox) {
                const old=document.querySelector('.side-inbox');
                if (old) old.replaceWith(inbox);
                else document.querySelector('.side-foot')?.before(inbox);
            }
        } catch { /* Thử lại ở chu kỳ sau khi mạng gián đoạn. */ }
        finally {busy=false;}
    }
    setInterval(refresh,10000);
    document.addEventListener('visibilitychange',refresh);
})();