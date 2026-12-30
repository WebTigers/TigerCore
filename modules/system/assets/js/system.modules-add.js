// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * system.modules-add.js
 *
 * Add Module — the aggregated directory/marketplace browser: search across every connected
 * source, the listing detail modal, install from the registry / a URL / an upload, and the
 * TigerPASS tab. Everything goes through /api (System_Service_Modules); this only draws.
 *
 * Registered by the view with $this->pageScript(); the view owns the markup, this owns the
 * behavior. Localized strings arrive through the $this->i18n() carrier (Tiger.t).
 */
document.addEventListener('DOMContentLoaded', function () {
    var fb = document.getElementById('mod-feedback');
    var PASS_CHECKOUT = fb.getAttribute('data-pass-checkout') || '';
    // Tell the checkout which site the key is for: a TigerPASS key binds to one domain, and this install is
    // the site it is being bought from, so the seller's checkout fills that in and locks it (MARKETPLACE.md §6).
    // `product` names what is being bought, so the checkout can post the key back as {tiger_license_key, product}.
    var PASS_ORIGIN = '';
    if (PASS_CHECKOUT) {
        PASS_CHECKOUT += (PASS_CHECKOUT.indexOf('?') < 0 ? '?' : '&') + 'product=tigerpass&origin=' + encodeURIComponent(window.location.origin);
        try { PASS_ORIGIN = new URL(PASS_CHECKOUT, window.location.href).origin; } catch (e) { PASS_ORIGIN = ''; }
    }
    var urlEl = document.getElementById('mod-url'), refEl = document.getElementById('mod-ref');
    var modalEl = document.getElementById('mod-detail');
    var modal = new bootstrap.Modal(modalEl);
    var head = document.getElementById('mod-detail-head'), body = document.getElementById('mod-detail-body'), foot = document.getElementById('mod-detail-foot');

    // Install state + the per-user nag preference — set from every search payload (and the TigerPASS tab).
    var passHas = false, nagShow = true, nagDisabled = false;

    function esc(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
    function badge(t,cls){ return '<span class="badge text-bg-'+cls+' me-1">'+esc(t)+'</span>'; }
    // The module manager's ONE CSRF token (#mod-token) — posted with every call; the writes require it (TIGER-528).
    function csrf(){ var t=document.querySelector('#mod-token [name="_csrf"]'); return t ? t.value : ''; }
    function api(method,data){ var b=new URLSearchParams(Object.assign({module:'system',service:'modules',method:method},data,{_csrf:csrf()})); return fetch('/api',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body:b}).then(function(r){return r.json();}); }
    var imgErr = "this.style.display='none'";

    // ---------- the detail modal (unchanged review-before-install path) ----------
    function openDetail(repo, ref, extra, btn){
        extra = extra || {};
        head.innerHTML = '<h5 class="modal-title mb-0">Loading…</h5>';
        body.innerHTML = '<div class="text-center py-5"><span class="spinner-border"></span></div>';
        foot.innerHTML = '';
        modal.show();
        // A marketplace (live-api) listing carries slug+source_id → the server serves its review copy from
        // the index (private paid-module repos have no public module.json to fetch). A pasted URL / Directory
        // listing has no source → the server takes the GitHub path.
        var task = function(){ return api('inspect', (extra.slug && extra.source_id)
            ? { slug: extra.slug, source: extra.source_id, url: repo, ref: ref || '' }
            : { url: repo, ref: ref || '' }); };
        (btn ? TigerButton.run(btn, task) : task()).then(function(res){
            if (res.result !== 1){ body.innerHTML = ''; (res.messages||[]).forEach(function(m){ TigerDOM.notify(body, m.message, { type: m.class, replace: false }); }); return; }
            renderDetail(Object.assign({}, res.data, { _extra: extra }));
        }).catch(function(){ TigerDOM.notify(body, Tiger.t('networkErrorShort'), { type: 'error' }); });
    }

    function renderDetail(d){
        var m = d.manifest, x = d._extra || {}, req = m.requires || {};
        var logo = x.logo || '';
        var vendor = x.vendor || m.author || '';
        head.innerHTML =
            (logo ? '<img src="'+esc(logo)+'" alt="" class="mod-logo" onerror="'+imgErr+'">' : '') +
            '<div><h5 class="modal-title mb-0">'+esc(m.name)+' '+(m.version?'<span class="text-body-secondary fs-6">v'+esc(m.version)+'</span>':'')+'</h5>'+
            '<div class="small text-body-secondary">'+(vendor?esc(vendor)+' · ':'')+'<code>/'+esc(m.slug)+'</code></div></div>';

        var reqBits=[]; if(req.tiger)reqBits.push('Tiger '+esc(req.tiger)); if(req.php)reqBits.push('PHP '+esc(req.php));
        var avail = x.availability || '';
        var pricing = (x.pricing && x.pricing.model) || m.pricing;
        var media = [];
        if (x.video && x.video.src){ media.push({ type: x.video.type || 'video', src: x.video.src, poster: x.video.poster || '' }); }
        (Array.isArray(x.screenshots) ? x.screenshots : []).forEach(function(s){ media.push({ type:'image', src:s }); });
        var gallery = media.length ? '<div class="mod-shots d-flex flex-wrap gap-2">' +
            media.map(function(it,i){
                if (it.type === 'video' || it.type === 'iframe'){
                    return '<span class="mod-shot-vid" data-media="'+i+'" title="Play video">' +
                        (it.poster ? '<img src="'+esc(it.poster)+'" alt="" onerror="'+imgErr+'">' : '') +
                        '<i class="fa-solid fa-circle-play"></i></span>';
                }
                return '<img src="'+esc(it.src)+'" class="mod-shot" data-media="'+i+'" loading="lazy" alt="screenshot '+(i+1)+'" onerror="'+imgErr+'">';
            }).join('') +
            '</div>' : '';
        body.innerHTML =
            (x.hero ? '<img src="'+esc(x.hero)+'" alt="" class="mod-hero" onerror="'+imgErr+'">' : '') +
            gallery +
            '<div class="mb-2">' +
              availBadgeHTML(avail || (pricing==='free'?'free':(pricing==='freemium'?'freemium':(pricing==='licensed'?'pass':'')))) +
              (d.repo ? '<a href="'+esc(d.repo)+'" target="_blank" rel="noopener" class="badge text-bg-light text-decoration-none"><i class="fa-brands fa-github me-1"></i>'+esc(d.repo.replace('https://github.com/',''))+'@'+esc(d.ref)+'</a>' : '') +
              (reqBits.length?' <span class="small text-body-secondary ms-1">Requires '+reqBits.join(', ')+'</span>':'') +
            '</div>' +
            ((m.compat && !m.compat.ok && m.compat.message) ? '<div class="alert alert-warning py-2 px-3 small mb-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>'+esc(m.compat.message)+'</div>' : '') +
            (m.description ? '<p>'+esc(m.description)+'</p>' : '') +
            (d.description_html ? '<hr><div class="mod-readme">'+d.description_html+'</div>' : '<p class="text-body-secondary small">No TIGER.md provided.</p>');

        body.querySelectorAll('[data-media]').forEach(function(el){
            el.addEventListener('click', function(){
                if (window.TigerLightbox){ TigerLightbox.open(media.map(function(it){ return { type: it.type, src: it.src }; }), +el.getAttribute('data-media')); }
            });
        });

        // Footer: a PASS-covered module you don't yet own → route to the subscription, not a dead Install.
        if (d.installed){
            foot.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>Installed'+(d.installed_version?' (v'+esc(d.installed_version)+')':'')+'</span>';
        } else if (avail === 'pass' && !passHas){
            foot.innerHTML = '<button type="button" class="btn btn-warning" id="mod-getpass"><i class="fa-solid fa-paw me-1"></i>Get TigerPASS</button>';
            var gp = document.getElementById('mod-getpass');
            if (gp){ gp.addEventListener('click', function(){ modal.hide(); openPass(m.name); }); }
        } else if (avail === 'paid'){
            // Per-vendor paid (single-module direct-buy): Buy (popup checkout + postMessage hand-off) or
            // paste an existing key. Both first pin the vendor's signing key (one-time consent).
            var buyVendor = (x.pricing && x.pricing.vendor) || '';
            var buyProduct = m.slug;
            var buyCheckout = (x.pricing && (x.pricing.checkout_url || x.pricing.pro_url)) || '';
            foot.innerHTML =
                (buyVendor && buyCheckout ? '<button type="button" class="btn btn-primary" id="mod-buy"><i class="fa-solid fa-cart-shopping me-1"></i>Buy</button> ' : '') +
                (buyVendor ? '<button type="button" class="btn btn-outline-secondary" id="mod-havekey"><i class="fa-solid fa-key me-1"></i>I have a key</button>'
                           : '<span class="text-body-secondary small">This paid module doesn\'t declare a vendor to buy from.</span>');
            var buyBtn = document.getElementById('mod-buy');
            if (buyBtn){ buyBtn.addEventListener('click', function(){ startBuy(buyVendor, buyProduct, buyCheckout, m.name); }); }
            var haveKey = document.getElementById('mod-havekey');
            if (haveKey){ haveKey.addEventListener('click', function(){ pasteKey(buyVendor, buyProduct, m.name); }); }
        } else if (avail === 'pass' && passHas){
            // A PASS module this install is entitled to. It is LICENSED, so it installs through the license
            // authority (installLicensed → signed download → verify → install), never the plain repo-URL path —
            // its repo is private, and the URL installer refuses an unsigned licensed artifact anyway. No key is
            // sent: the server resolves the install's activated TigerPASS key in-process.
            var passVendor = (x.pricing && x.pricing.vendor) || '';
            foot.innerHTML = '<button type="button" class="btn btn-primary" id="mod-do"><i class="fa-solid fa-download me-1"></i>Install</button>';
            var passBtn = document.getElementById('mod-do');
            if (passBtn){ passBtn.addEventListener('click', function(){ installViaPass(passVendor, m.slug, m.name); }); }
        } else {
            foot.innerHTML = '<button type="button" class="btn btn-primary" id="mod-do"><i class="fa-solid fa-download me-1"></i>Install</button>';
            var doBtn = document.getElementById('mod-do');
            if (doBtn){ doBtn.addEventListener('click', function(){ doInstall(d.repo, d.ref, false); }); }
        }
    }

    // Install a PASS module under the install's TigerPASS: consent → vendor trust (once) → installLicensed.
    function installViaPass(vendor, product, name){
        var b = document.getElementById('mod-do');
        TigerModal.confirm({
            title: Tiger.t('confirmInstallTitle'),
            body: Tiger.t('confirmInstallBody'),
            confirmLabel: Tiger.t('confirmInstallOk'),
            variant: 'primary'
        }).then(function(ok){
            if (!ok){ return; }
            return ensureVendor(vendor, name).then(function(trusted){
                if (!trusted){ return; }
                return TigerButton.run(b, function(){
                    return api('installLicensed', { vendor: vendor, product: product });
                }).then(function(res){
                    if (res.result===1){ window.location=res.redirect||'/system/modules'; return; }
                    modal.hide(); fb.innerHTML=''; (res.messages||[]).forEach(function(mm){ TigerDOM.notify(fb, mm.message, { type: mm.class, replace: false }); }); window.scrollTo({top:0,behavior:'smooth'});
                });
            });
        }).catch(function(){});
    }

    function doInstall(repo, ref, isUpdate){
        var b=document.getElementById('mod-do');
        TigerModal.confirm({
            title: isUpdate ? Tiger.t('confirmUpdateTitle') : Tiger.t('confirmInstallTitle'),
            body: Tiger.t('confirmInstallBody'),
            confirmLabel: isUpdate ? Tiger.t('confirmUpdateOk') : Tiger.t('confirmInstallOk'),
            variant: 'primary'
        }).then(function(ok){
            if (!ok){ return; }
            return TigerButton.run(b, function(){
                return api('install',{url:repo,ref:ref,force:isUpdate?1:0});
            }).then(function(res){
                if (res.result===1){ window.location=res.redirect||'/system/modules'; return; }
                modal.hide(); fb.innerHTML=''; (res.messages||[]).forEach(function(m){ TigerDOM.notify(fb, m.message, { type: m.class, replace: false }); }); window.scrollTo({top:0,behavior:'smooth'});
            });
        }).catch(function(){});
    }

    // ---------- per-vendor paid buy flow (connect/pin → checkout popup → postMessage → installLicensed) ----------
    // One-time consent: fetch the vendor's key, show its fingerprint, pin it. Resolves true when trusted.
    function ensureVendor(vendor, name){
        if (!vendor){ TigerDOM.notify(fb, Tiger.t('noVendor'), { type: 'error' }); return Promise.resolve(false); }
        return api('connectVendor', { vendor: vendor }).then(function(res){
            if (res.result !== 1){ (res.messages||[]).forEach(function(mm){ TigerDOM.notify(fb, mm.message, { type: mm.class }); }); return false; }
            var c = res.data;
            if (c.pinned && !c.changed){ return true; }   // already trusted, key unchanged
            return TigerModal.confirm({
                title: c.changed ? Tiger.t('trustTitleChanged') : Tiger.t('trustTitle'),
                body: Tiger.t('trustBody', name, vendor, c.fingerprint,
                    c.changed ? Tiger.t('trustChangedClause') : Tiger.t('trustOnceClause')),
                confirmLabel: Tiger.t('trustConfirm'), variant: c.changed ? 'danger' : 'primary'
            }).then(function(ok){
                if (!ok){ return false; }
                return api('pinVendor', { vendor: vendor }).then(function(r){
                    if (r.result !== 1){ (r.messages||[]).forEach(function(mm){ TigerDOM.notify(fb, mm.message, { type: mm.class }); }); return false; }
                    return true;
                });
            });
        });
    }

    // Install a bought/pasted key via the authority (signed download → verify → install → remember license).
    function installBought(vendor, product, key, name){
        foot.innerHTML = '<span class="text-body-secondary"><span class="spinner-border spinner-border-sm me-2"></span>Installing ' + esc(name) + '…</span>';
        return api('installLicensed', { vendor: vendor, product: product, key: key }).then(function(res){
            if (res.result === 1){ window.location = res.redirect || '/system/modules'; return; }
            (res.messages||[]).forEach(function(mm){ TigerDOM.notify(fb, mm.message, { type: mm.class }); });
            foot.innerHTML = '<button type="button" class="btn btn-outline-secondary" id="mod-retrykey"><i class="fa-solid fa-key me-1"></i>Try your key again</button>';
            var rk = document.getElementById('mod-retrykey'); if (rk){ rk.addEventListener('click', function(){ pasteKey(vendor, product, name); }); }
        }).catch(function(){ TigerDOM.notify(fb, Tiger.t('installFailedNetwork'), { type: 'error' }); });
    }

    // Buy: pin (once) → open the seller's hosted checkout in a popup → auto-install on the postMessage
    // hand-off ({tiger_license_key, product} from the checkout's origin); paste fallback if it doesn't fire.
    function startBuy(vendor, product, checkout, name){
        ensureVendor(vendor, name).then(function(trusted){
            if (!trusted){ return; }
            var origin = ''; try { origin = new URL(checkout).origin; } catch(e){}
            // Hand the checkout the product + where to post the key back.
            var url = checkout + (checkout.indexOf('?') < 0 ? '?' : '&') +
                'product=' + encodeURIComponent(product) + '&origin=' + encodeURIComponent(location.origin);
            var pop = window.open(url, 'tigerbuy', 'width=540,height=760');
            if (!pop){ TigerDOM.notify(fb, Tiger.t('popupBlocked'), { type: 'alert' }); return; }

            var done = false;
            function stop(){ done = true; window.removeEventListener('message', onMsg); clearInterval(poll); }
            function onMsg(e){
                if (done) { return; }
                if (origin && e.origin !== origin) { return; }             // only the seller's checkout origin
                var d2 = e.data || {};
                var key = d2.tiger_license_key || (d2.tiger === 'license' ? d2.key : '');
                if (key){ stop(); try { pop.close(); } catch(_){} installBought(vendor, (d2.product || product), String(key), name); }
            }
            window.addEventListener('message', onMsg);

            foot.innerHTML = '<span class="text-body-secondary"><span class="spinner-border spinner-border-sm me-2"></span>Waiting for your purchase…</span> '
                + '<button type="button" class="btn btn-sm btn-link" id="mod-buykey">enter a key instead</button>';
            var bk = document.getElementById('mod-buykey'); if (bk){ bk.addEventListener('click', function(){ stop(); try { pop.close(); } catch(_){} pasteKey(vendor, product, name); }); }

            // If they close the popup without the hand-off firing, offer the paste path.
            var poll = setInterval(function(){
                if (pop.closed && !done){ stop();
                    foot.innerHTML = '<button type="button" class="btn btn-primary" id="mod-afterbuy"><i class="fa-solid fa-key me-1"></i>Enter your license key</button>';
                    var ab = document.getElementById('mod-afterbuy'); if (ab){ ab.addEventListener('click', function(){ pasteKey(vendor, product, name); }); }
                }
            }, 700);
        });
    }

    // Fallback: paste a key you already have (or bought without the auto hand-off).
    function pasteKey(vendor, product, name){
        ensureVendor(vendor, name).then(function(trusted){
            if (!trusted){ return; }
            TigerModal.prompt({
                title: Tiger.t('licenseTitle'), label: Tiger.t('licenseLabel', name),
                placeholder: Tiger.t('licensePlaceholder'), confirmLabel: Tiger.t('licenseConfirm')
            }).then(function(key){
                if (key === null){ return; }
                key = String(key).trim(); if (!key){ return; }
                installBought(vendor, product, key, name);
            });
        });
    }

    document.getElementById('mod-check').addEventListener('click', function(){ var u=urlEl.value.trim(); if(u){ openDetail(u, refEl.value.trim(), {}, this); } });
    urlEl.addEventListener('keydown', function(e){ if(e.key==='Enter'){ document.getElementById('mod-check').click(); } });

    // ---------- upload install (TigerUpload; unchanged) ----------
    var uploadBtn = document.getElementById('mod-upload'), fileEl = document.getElementById('mod-file');
    var dropzone = document.getElementById('mod-dropzone'), dropLabel = document.getElementById('mod-drop-label');
    var prog = document.getElementById('mod-progress'), progBar = document.getElementById('mod-progress-bar');
    var staged = null;

    if (window.TigerUpload && dropzone) {
        var showUploadTab = function(){ var b = document.getElementById('tab-upload-btn'); if (b && window.bootstrap) { bootstrap.Tab.getOrCreateInstance(b).show(); } };
        // The site's own limit (the smaller of upload_max_filesize and post_max_size), so a zip PHP would throw
        // away is refused here, with the server's message that names the limit and how to raise it (TIGER-586).
        var siteLimit = parseInt(fb.getAttribute('data-upload-limit') || '0', 10) || 0;
        var tooLarge  = fb.getAttribute('data-upload-too-large') || '';
        var up = TigerUpload.create({
            url: '/api', field: 'archive', accept: ['.zip'], maxSize: siteLimit > 0 ? Math.min(siteLimit, 50 * 1048576) : 50 * 1048576,
            multiple: false, auto: false,
            csrf: csrf(),   // multipart: the token rides in the same FormData as the archive (TIGER-528)
            params: { module: 'system', service: 'modules', method: 'upload' }
        });
        up.fromInput(fileEl);
        up.dropOnWindow({ label: Tiger.t('dropLabel'), sublabel: Tiger.t('dropSublabel'), onDrop: showUploadTab });
        up.subscribe({
            onAdd: function (item) {
                staged = item;
                dropLabel.innerHTML = '<i class="fa-solid fa-file-zipper text-success me-1"></i>' + esc(item.name) +
                    ' <span class="text-body-secondary">(' + (item.size / 1048576).toFixed(1) + ' MB)</span>';
                dropzone.classList.add('has-file');
                prog.classList.add('d-none'); progBar.style.width = '0%';
                uploadBtn.disabled = false;
            },
            onProgress: function (item) { prog.classList.remove('d-none'); progBar.style.width = item.percent + '%'; },
            onSuccess: function (item) { progBar.style.width = '100%'; window.location = item.redirect || '/system/modules'; },
            onError: function (item) {
                fb.innerHTML = ''; TigerDOM.notify(fb, item.error || Tiger.t('uploadFailed'), { type: 'error' });
                window.scrollTo({ top: 0, behavior: 'smooth' });
                prog.classList.add('d-none'); uploadBtn.disabled = false;
            },
            onReject: function (info) {
                var overSite = siteLimit > 0 && info.size > siteLimit && tooLarge;
                fb.innerHTML = ''; TigerDOM.notify(fb, overSite ? tooLarge : info.error, { type: overSite ? 'error' : 'alert' });
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
        dropzone.addEventListener('click', function () { fileEl.click(); });
        dropzone.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileEl.click(); } });
        uploadBtn.addEventListener('click', function () {
            if (!staged) { TigerDOM.notify(fb, Tiger.t('chooseZip'), { type: 'alert' }); return; }
            TigerModal.confirm({
                title: Tiger.t('confirmInstallUploadTitle'),
                body: Tiger.t('confirmInstallUpload'),
                confirmLabel: Tiger.t('confirmInstallUploadOk'),
                variant: 'primary'
            }).then(function (ok) {
                if (!ok) { return; }
                uploadBtn.disabled = true;
                up.start();
            });
        });
    }

    // ================= registry search + filters + cards =================
    var searchEl=document.getElementById('mod-search'), sortEl=document.getElementById('mod-sort'),
        results=document.getElementById('mod-results'), typeFilter=document.getElementById('mod-type-filter'),
        catFilter=document.getElementById('mod-cat-filter'), availFilter=document.getElementById('mod-avail-filter'), t;
    var allResults=[], activeType='', activeCat='', activeAvail='', grid=null,
        typeLabels={}, catsByType={}, pillsBuilt=false;
    if (searchEl){
        searchEl.addEventListener('input', function(){ clearTimeout(t); t=setTimeout(runSearch,250); });
        if (sortEl){ sortEl.addEventListener('change', runSearch); }
        runSearch();
    }
    function humanize(id){ return String(id||'').replace(/[-_]/g,' ').replace(/\b\w/g,function(c){return c.toUpperCase();}); }
    function setTaxonomy(tax){
        typeLabels={}; catsByType={};
        var types=(tax&&tax.types)||[], cats=(tax&&tax.categories)||[];
        if (!types.length){
            var seen={};
            allResults.forEach(function(m){ var ty=m.type; if(ty && !seen[ty]){ seen[ty]=1; types.push({id:ty,label:humanize(ty)}); } });
            types.sort(function(a,b){ return a.label.localeCompare(b.label); });
        }
        types.forEach(function(ty){ typeLabels[ty.id]=ty.label||humanize(ty.id); });
        cats.forEach(function(c){ (c.types||[]).forEach(function(ty){ (catsByType[ty]=catsByType[ty]||[]).push(c); }); });
        return types;
    }
    function renderTypePills(types){
        if (!typeFilter){ return; }
        var html='<li class="nav-item"><button type="button" class="nav-link'+(activeType===''?' active':'')+'" data-type="">All</button></li>';
        types.forEach(function(ty){
            html+='<li class="nav-item"><button type="button" class="nav-link'+(activeType===ty.id?' active':'')+'" data-type="'+esc(ty.id)+'">'+esc(ty.label||humanize(ty.id))+'</button></li>';
        });
        typeFilter.innerHTML=html;
        typeFilter.querySelectorAll('[data-type]').forEach(function(btn){
            btn.addEventListener('click', function(){
                typeFilter.querySelectorAll('.nav-link').forEach(function(b){ b.classList.remove('active'); });
                btn.classList.add('active');
                activeType=btn.getAttribute('data-type'); activeCat='';
                renderCatPills();
                applyFilter();
            });
        });
        renderCatPills();
    }
    function renderCatPills(){
        if (!catFilter){ return; }
        var cats=catsByType[activeType]||[];
        if (!activeType || !cats.length){ catFilter.innerHTML=''; catFilter.classList.add('d-none'); return; }
        catFilter.classList.remove('d-none');
        var html='<li class="nav-item"><button type="button" class="nav-link'+(activeCat===''?' active':'')+'" data-cat="">All</button></li>';
        cats.forEach(function(c){
            html+='<li class="nav-item"><button type="button" class="nav-link'+(activeCat===c.id?' active':'')+'" data-cat="'+esc(c.id)+'">'+esc(c.label||humanize(c.id))+'</button></li>';
        });
        catFilter.innerHTML=html;
        catFilter.querySelectorAll('[data-cat]').forEach(function(btn){
            btn.addEventListener('click', function(){
                catFilter.querySelectorAll('.nav-link').forEach(function(b){ b.classList.remove('active'); });
                btn.classList.add('active');
                activeCat=btn.getAttribute('data-cat');
                applyFilter();
            });
        });
    }
    // Availability pills are static (the platform's pricing models), wired once.
    if (availFilter){
        availFilter.querySelectorAll('[data-avail]').forEach(function(btn){
            btn.addEventListener('click', function(){
                availFilter.querySelectorAll('.nav-link').forEach(function(b){ b.classList.remove('active'); });
                btn.classList.add('active');
                activeAvail=btn.getAttribute('data-avail');
                applyFilter();
            });
        });
    }

    function runSearch(refresh){
        var data = { q:searchEl.value.trim(), sort:(sortEl?sortEl.value:'featured') };
        if (refresh){ data.refresh = 1; }
        return api('search',data).then(function(res){
            if (res.result!==1) return;
            allResults=(res.data&&res.data.results)||[];
            passHas = !!(res.data && res.data.pass && res.data.pass.has);
            var nag = (res.data && res.data.nag) || {};
            nagShow = nag.show !== false;
            nagDisabled = !!nag.disabled;
            if (!pillsBuilt){ renderTypePills(setTaxonomy(res.data&&res.data.taxonomy)); pillsBuilt=true; }
            renderResults();
            renderBanner();
            renderPassTab({ has: passHas }, { show: nagShow, disabled: nagDisabled });
        });
    }
    var refreshEl = document.getElementById('mod-refresh');
    if (refreshEl){
        refreshEl.addEventListener('click', function(){
            TigerButton.run(this, function(){ return runSearch(true); })
                .then(function(){ if (window.TigerDOM && TigerDOM.toast){ TigerDOM.toast(Tiger.t('dirRefreshed'), { type:'success' }); } });
        });
    }
    function catList(m){ var c=m.category; return Array.isArray(c)?c:(c?[c]:[]); }

    // ---- badges + card ----
    // Availability → a themed badge. PASS is amber (🐯); owned PASS shows a check.
    function availBadgeHTML(avail){
        if (avail==='free')     return '<span class="badge text-bg-success-subtle text-success-emphasis border border-success-subtle me-1">free</span>';
        if (avail==='freemium') return '<span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle me-1">freemium</span>';
        if (avail==='paid')     return '<span class="badge text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle me-1">paid</span>';
        if (avail==='pass')     return passHas
            ? '<span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle me-1"><i class="fa-solid fa-paw me-1"></i>PASS <i class="fa-solid fa-check ms-1"></i></span>'
            : '<span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle me-1"><i class="fa-solid fa-paw me-1"></i>PASS</span>';
        return '';
    }
    function card(m,i){
        var type = m.type || '';
        var typeBadge = type ? ' <span class="badge text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">'+esc(typeLabels[type]||humanize(type))+'</span>' : '';
        var avail = m.availability || '';
        // Sponsored marker is only meaningful under the Featured sort (which surfaces them first); it
        // disappears when the buyer re-sorts, so promotion is always something they can opt past.
        var spon = (m.sponsored && (sortEl?sortEl.value:'featured')==='featured')
            ? ' <span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle" title="Promoted placement">'+esc(m.sponsored_label||'Sponsored')+'</span>' : '';
        var hero = m.hero ? '<img src="'+esc(m.hero)+'" class="mod-card-hero" alt="" onerror="'+imgErr+'">' : '';

        // Actions. EVERY card keeps "View more" (the review-before-install / read-the-TIGER.md path).
        // A PASS module you don't own ALSO gets the subscription CTA, after it — read about it first,
        // then subscribe. (A PASS module you already own just needs View more → Install.)
        // Every card has the same two buttons, so each carries the module's name in its accessible label —
        // otherwise a screen reader's button list is sixteen identical "View more"s (WCAG 2.4.6).
        var name = m.module||m.slug;
        var viewMore = '<button type="button" class="btn btn-sm btn-outline-primary" data-i="'+i+'" aria-label="View more about '+esc(name)+'">View more</button>';
        var getPass  = '<button type="button" class="btn btn-sm btn-warning" data-getpass="'+i+'" aria-label="Get TigerPASS for '+esc(name)+'"><i class="fa-solid fa-paw me-1" aria-hidden="true"></i>Get TigerPASS</button>';
        var action = '<div class="d-flex gap-2 flex-wrap">'+ viewMore + ((avail==='pass' && !passHas) ? getPass : '') +'</div>';

        // The card title is a real heading at the right level (page h1 → section h2 → card h3), styled like the
        // old bold line. It holds ONLY the name: the badges sit beside it, so the heading reads "TigerSSL", not
        // "TigerSSL Apps free". data-slug gives tests and agents a stable handle that doesn't depend on markup.
        return '<div class="mod-grid-item" data-slug="'+esc(m.slug||'')+'" data-type="'+esc(type)+'" data-category="'+esc(catList(m).join(' '))+'" data-avail="'+esc(avail)+'"><div class="mod-grid-item-content card'+(m.sponsored?' border-warning-subtle':'')+'">'+
            hero +
            '<div class="card-body d-flex gap-3">'+
              // A card with no logo (or one that fails to load) keeps a neutral tile in the logo's place, so every
              // card's text starts at the same indent instead of some jumping to the left edge.
              (m.logo
                ? '<img src="'+esc(m.logo)+'" alt="" class="mod-card-logo" onerror="this.removeAttribute(\'onerror\');this.removeAttribute(\'src\');this.classList.add(\'mod-card-logo-none\')">'
                : '<span class="mod-card-logo mod-card-logo-none" aria-hidden="true"><i class="fa-solid fa-puzzle-piece"></i></span>')+
              '<div class="flex-grow-1">'+
                '<div class="d-flex flex-wrap align-items-center gap-1"><h3 class="h6 mb-0 mod-card-title">'+esc(name)+'</h3>'+typeBadge+' '+availBadgeHTML(avail)+spon+'</div>'+
                '<div class="small text-body-secondary mb-1">'+esc(m.vendor||'')+'</div>'+
                '<p class="small text-body-secondary mb-2">'+esc(m.description||'')+'</p>'+
                action+
              '</div>'+
            '</div>'+
          '</div></div>';
    }
    function renderResults(){
        if (grid){ grid.destroy(); grid=null; }
        if (!allResults.length){ results.innerHTML='<div class="text-body-secondary small">No modules match.</div>'; return; }
        results.innerHTML = '<div class="mod-grid">'+allResults.map(card).join('')+'</div>'+
            '<div class="mod-empty text-body-secondary small d-none">No modules match these filters.</div>';
        grid = new Muuri(results.querySelector('.mod-grid'), { dragEnabled:false, layout:{ fillGaps:true } });
        applyFilter();
        results.querySelectorAll('img').forEach(function(img){
            img.addEventListener('load', function(){ if(grid){ grid.refreshItems().layout(); } });
        });
        results.querySelectorAll('[data-i]').forEach(function(b){
            b.addEventListener('click', function(){ var m=allResults[+b.getAttribute('data-i')]; openDetail(m.repository, m.ref, m, this); });
        });
        results.querySelectorAll('[data-getpass]').forEach(function(b){
            b.addEventListener('click', function(){ var m=allResults[+b.getAttribute('data-getpass')]; openPass(m.module||m.slug); });
        });
    }
    function matches(m){
        if (activeType && (m.type||'')!==activeType){ return false; }
        if (activeCat  && catList(m).indexOf(activeCat)<0){ return false; }
        if (activeAvail && (m.availability||'')!==activeAvail){ return false; }
        return true;
    }
    function applyFilter(){
        if (!grid){ return; }
        grid.filter(function(item){
            var el=item.getElement();
            var okType =!activeType  || el.getAttribute('data-type')===activeType;
            var okCat  =!activeCat   || (el.getAttribute('data-category')||'').split(' ').indexOf(activeCat)>=0;
            var okAvail=!activeAvail || el.getAttribute('data-avail')===activeAvail;
            return okType && okCat && okAvail;
        });
        var visible = allResults.filter(matches).length;
        var empty = results.querySelector('.mod-empty');
        if (empty){ empty.classList.toggle('d-none', visible>0); }
    }

    // ================= the TigerPASS funnel =================
    var passModalEl = document.getElementById('pass-modal');
    var passModal = new bootstrap.Modal(passModalEl);
    var passContent = document.getElementById('pass-content');

    function openPass(){
        renderPassModal();
        passModal.show();
    }

    // A lean key modal: a "Get My Key" button (opens the seller's Shop checkout in a new tab — the sales
    // pitch + pricing live THERE, not here) and a paste-key field that activates on a well-formed key.
    function renderPassModal(){
        passContent.innerHTML =
            '<div class="modal-header border-0 pb-0">'+
              '<div class="d-flex align-items-center gap-3">'+
                '<span class="d-inline-flex align-items-center justify-content-center rounded-3 text-bg-warning" style="width:42px;height:42px;font-size:22px"><i class="fa-solid fa-paw"></i></span>'+
                '<div><h5 class="modal-title mb-0" id="pass-title">TigerPASS</h5><div class="small text-body-secondary text-uppercase" style="letter-spacing:.04em">One key · every premium module</div></div>'+
              '</div>'+
              '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>'+
            '</div>'+
            '<div class="modal-body pt-3">'+
              '<div class="d-grid mb-1">'+
                '<a href="'+esc(PASS_CHECKOUT)+'" target="_blank" rel="opener" id="pass-get" class="btn btn-warning btn-lg d-flex align-items-center justify-content-center gap-2"><span class="fw-semibold">Get My Key</span><i class="fa-solid fa-arrow-right"></i></a>'+
              '</div>'+
              '<div class="d-flex align-items-center gap-2 text-body-secondary my-3" style="font-size:12px"><span class="flex-grow-1 border-top"></span>already have a key?<span class="flex-grow-1 border-top"></span></div>'+
              '<label class="form-label small fw-semibold" for="pass-key">Paste your TigerPASS key</label>'+
              '<input type="text" class="form-control font-monospace" id="pass-key" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" autocomplete="off" spellcheck="false" aria-describedby="pass-key-help">'+
              '<div class="invalid-feedback" id="pass-key-err">That key isn\'t valid for this domain. Check it, or resend it to your email from webtigers.com.</div>'+
              '<div class="form-text" id="pass-key-help">Your key is on the confirmation page after checkout (and emailed to you). Paste it here and it activates automatically.</div>'+
            '</div>';
        var input = document.getElementById('pass-key');
        var errEl = document.getElementById('pass-key-err');
        var pending = false;
        function tryActivate(){
            var v = input.value.trim().toLowerCase();
            input.classList.remove('is-invalid','is-valid');
            if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(v)) { return; }   // wait for a full, well-formed key (a UUID)
            if (pending) { return; }
            pending = true;
            api('activatePass', { key: v }).then(function(res){
                pending = false;
                if (res.result===1){
                    input.classList.add('is-valid');
                    passHas = true;
                    passModal.hide();
                    if (window.TigerDOM && TigerDOM.toast){ TigerDOM.toast(Tiger.t('tigerpassWelcome'), { type:'success' }); }
                    renderResults();     // flip every PASS card to a plain Install
                    renderBanner();      // banner disappears now that PASS is active
                    return;
                }
                input.classList.add('is-invalid');
                var msg = (res.messages && res.messages[0] && res.messages[0].message) || '';
                if (msg && errEl){ errEl.textContent = msg; }
            }).catch(function(){ pending=false; input.classList.add('is-invalid'); });
        }
        input.addEventListener('input', tryActivate);

        // The key hand-off (MARKETPLACE.md §6, TIGER-524): open the checkout as a popup that keeps
        // window.opener, then take {tiger_license_key} from THAT origin only and activate it as if pasted.
        // A blocked popup falls back to the link (a tab that still has an opener); pasting always works.
        var get = document.getElementById('pass-get');
        if (get && PASS_ORIGIN) {
            get.addEventListener('click', function(e){
                var pop = window.open(PASS_CHECKOUT, 'tigerpass', 'width=560,height=820');
                if (pop) { e.preventDefault(); try { pop.focus(); } catch(x){} }
            });
        }
        if (passListener) { window.removeEventListener('message', passListener); }
        passListener = function(e){
            if (!PASS_ORIGIN || e.origin !== PASS_ORIGIN) { return; }              // only the seller's checkout
            var d = e.data || {};
            var key = typeof d.tiger_license_key === 'string' ? d.tiger_license_key.trim().toLowerCase() : '';
            if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(key)) { return; }
            input.value = key;
            tryActivate();
        };
        window.addEventListener('message', passListener);
        setTimeout(function(){ try { input.focus(); } catch(e){} }, 200);
    }
    var passListener = null;

    // ---- persistent value banner (only when there's no active PASS, and the user hasn't snoozed/disabled it) ----
    function renderBanner(){
        var slot = document.getElementById('pass-banner');
        if (!slot) return;
        if (passHas || !nagShow){ slot.innerHTML=''; return; }   // active PASS, disabled, or still snoozed → hidden
        var count = allResults.filter(function(m){ return (m.availability||'')==='pass'; }).length;
        if (!count){ slot.innerHTML=''; return; }   // nothing to sell → no banner
        slot.innerHTML =
            '<div class="alert alert-warning d-flex align-items-center gap-3 mb-4" role="alert">'+
              '<i class="fa-solid fa-paw fs-5"></i>'+
              '<div class="flex-grow-1"><strong>TigerPASS — $5/mo</strong> unlocks every premium module and theme. '+
                count+' premium module'+(count===1?'':'s')+' included here, and every future one. <span class="text-body-secondary">Included with your subscription, never per-module.</span></div>'+
              '<button type="button" class="btn btn-sm btn-warning text-nowrap" id="pass-banner-cta">Learn more</button>'+
              '<button type="button" class="btn-close" id="pass-banner-x" aria-label="Dismiss for 30 days" title="Dismiss for 30 days"></button>'+
            '</div>';
        var cta = document.getElementById('pass-banner-cta');
        if (cta){ cta.addEventListener('click', function(){ openPass(null); }); }
        var x = document.getElementById('pass-banner-x');
        if (x){ x.addEventListener('click', function(){
            nagShow = false;
            var alertEl = slot.querySelector('.alert');
            if (window.TigerDOM && TigerDOM.collapse && alertEl){ TigerDOM.collapse(alertEl); setTimeout(function(){ slot.innerHTML=''; }, 450); }
            else { slot.innerHTML=''; }
            api('snoozePassNag', {});   // persist the 30-day snooze (per user)
        }); }
    }

    // ---- TigerPASS tab: status + the "Disable TigerPASS nag alert" switch ----
    function renderPassTab(pass, nag, seats){
        var toggle = document.getElementById('pass-nag-toggle');
        var status = document.getElementById('pass-tab-status');
        var seatEl = document.getElementById('pass-tab-seats');
        if (toggle && nag){ toggle.checked = !!nag.disabled; }
        // Multi-domain installs: "N of M domains covered" (TIGER-505) — shown only when there IS more than one domain.
        if (seatEl && seats !== undefined){   // a search payload carries no seats — leave the line as passInfo drew it
            if (seats && seats.enabled && seats.total > 1){
                seatEl.textContent = Tiger.t('seatsSummary', seats.covered, seats.total) + ' ';
                var a = document.createElement('a');
                a.href = '/system/sites';
                a.textContent = Tiger.t('seatsManage');
                seatEl.appendChild(a);
                seatEl.hidden = false;
            } else {
                seatEl.hidden = true;
            }
        }
        if (status){
            status.innerHTML = (pass && pass.has)
                ? '<div class="alert alert-success d-flex align-items-center gap-2 mb-0"><i class="fa-solid fa-circle-check"></i><div>TigerPASS is <strong>active</strong> on this install — every premium module and theme is unlocked.</div></div>'
                : '<div class="alert alert-warning d-flex align-items-center gap-2 mb-0"><i class="fa-solid fa-paw"></i><div>No active TigerPASS. Unlock the whole premium shelf from any premium module’s card.</div></div>';
        }
    }
    var passTabBtn = document.getElementById('tab-pass-btn');
    if (passTabBtn){
        passTabBtn.addEventListener('shown.bs.tab', function(){
            // Fetch fresh status even when the registry (and its search) is unreachable.
            api('passInfo', {}).then(function(res){ if (res.result===1){ renderPassTab(res.data.pass, res.data.nag, res.data.seats); } });
        });
    }
    var passNagToggle = document.getElementById('pass-nag-toggle');
    if (passNagToggle){
        passNagToggle.addEventListener('change', function(){
            var on = passNagToggle.checked;
            api('setPassNag', { disabled: on ? 1 : 0 }).then(function(res){
                if (res.result === 1){
                    nagDisabled = !!(res.data.nag && res.data.nag.disabled);
                    nagShow = res.data.nag ? (res.data.nag.show !== false) : nagShow;
                    renderBanner();
                    if (window.TigerDOM && TigerDOM.toast){ TigerDOM.toast(on ? Tiger.t('nagDisabled') : Tiger.t('nagEnabled'), { type:'success' }); }
                } else {
                    passNagToggle.checked = !on;   // revert on failure
                    (res.messages||[]).forEach(function(m){ TigerDOM.notify(fb, m.message, { type: m.class }); });
                }
            }).catch(function(){ passNagToggle.checked = !on; });
        });
    }

    // ---- Marketplaces tab: list + connect + manage catalog sources ----
    var srcList = document.getElementById('src-list');
    function kindLabel(k){ return k === 'git-index' ? 'Directory' : 'Marketplace'; }
    function kindBadge(k){ return '<span class="badge text-bg-light border">'+esc(kindLabel(k))+'</span>'; }
    function originBadge(o){
        if (o === 'default') return '<span class="badge text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Built-in</span>';
        if (o === 'module')  return '<span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle">Module</span>';
        return '<span class="badge text-bg-success-subtle text-success-emphasis border border-success-subtle">Connected</span>';
    }
    function renderSources(list){
        if (!srcList) return;
        if (!list || !list.length){ srcList.innerHTML = '<div class="text-body-secondary small">No sources.</div>'; return; }
        var rows = list.map(function(s){
            var provider = s.provider ? ' <span class="small text-body-secondary">· '+esc(s.provider)+'</span>' : '';
            var remove = (s.origin === 'connected')
                ? '<button type="button" class="btn btn-sm btn-outline-danger" data-src-remove="'+esc(s.id)+'" aria-label="Remove" title="Remove"><i class="fa-solid fa-trash"></i></button>'
                : '<span class="text-body-secondary small" title="Built-in and module sources can be disabled but not removed">—</span>';
            return '<tr>'+
                '<td><div class="fw-semibold">'+esc(s.label||s.id)+'</div>'+
                    '<div class="small">'+kindBadge(s.kind)+' '+originBadge(s.origin)+provider+'</div></td>'+
                '<td class="small text-body-secondary text-truncate" style="max-width:260px" title="'+esc(s.url||'')+'">'+esc(s.url||'—')+'</td>'+
                '<td style="width:88px"><input type="number" class="form-control form-control-sm" value="'+(parseInt(s.priority,10)||0)+'" min="0" aria-label="Priority" data-src-priority="'+esc(s.id)+'"></td>'+
                '<td style="width:64px"><div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" '+(s.enabled?'checked':'')+' aria-label="Enabled" data-src-enabled="'+esc(s.id)+'"></div></td>'+
                '<td class="text-end" style="width:56px">'+remove+'</td>'+
            '</tr>';
        }).join('');
        srcList.innerHTML =
            '<table class="table table-sm align-middle mb-0">'+
              '<thead><tr class="small text-body-secondary"><th>Name</th><th>Index URL</th><th>Priority</th><th>On</th><th></th></tr></thead>'+
              '<tbody>'+rows+'</tbody></table>';
        srcList.querySelectorAll('[data-src-enabled]').forEach(function(el){
            el.addEventListener('change', function(){ updateSource(el.getAttribute('data-src-enabled'), { enabled: el.checked ? 1 : 0 }); });
        });
        srcList.querySelectorAll('[data-src-priority]').forEach(function(el){
            el.addEventListener('change', function(){ updateSource(el.getAttribute('data-src-priority'), { priority: el.value }); });
        });
        srcList.querySelectorAll('[data-src-remove]').forEach(function(el){
            el.addEventListener('click', function(){
                TigerModal.confirm({
                    title: Tiger.t('confirmRemoveMarketplaceTitle'),
                    body: Tiger.t('confirmRemoveMarketplace'),
                    confirmLabel: Tiger.t('confirmRemoveMarketplaceOk'),
                    variant: 'danger'
                }).then(function(ok){
                    if (!ok){ return; }
                    TigerButton.run(el, function(){ return api('removeSource', { id: el.getAttribute('data-src-remove') }); })
                        .then(handleSrcResp);
                });
            });
        });
    }
    function updateSource(id, data){ api('updateSource', Object.assign({ id: id }, data)).then(function(res){ handleSrcResp(res, true); }); }
    function handleSrcResp(res, quiet){
        if (res.result === 1){
            if (res.data && res.data.sources){ renderSources(res.data.sources); }
            if (!quiet){ (res.messages||[]).forEach(function(m){ if (window.TigerDOM && TigerDOM.toast){ TigerDOM.toast(m.message, { type:m.class }); } }); }
        } else {
            (res.messages||[]).forEach(function(m){ if (window.TigerDOM && TigerDOM.toast){ TigerDOM.toast(m.message, { type:m.class }); } });
        }
    }
    function loadSources(){ api('sources', {}).then(function(res){ if (res.result===1){ renderSources(res.data.sources); } }); }
    var srcTabBtn = document.getElementById('tab-sources-btn');
    if (srcTabBtn){ srcTabBtn.addEventListener('shown.bs.tab', loadSources); }
    var srcConnectBtn = document.getElementById('src-connect');
    if (srcConnectBtn){
        srcConnectBtn.addEventListener('click', function(){
            var label = document.getElementById('src-label').value.trim();
            var url   = document.getElementById('src-url').value.trim();
            var kind  = document.getElementById('src-kind').value;
            var fbSrc = document.getElementById('src-connect-feedback');
            TigerButton.run(this, function(){ return api('connectSource', { label:label, url:url, kind:kind }); })
              .then(function(res){
                  if (res.result === 1){
                      document.getElementById('src-label').value=''; document.getElementById('src-url').value='';
                      renderSources(res.data.sources);
                      TigerDOM.notify(fbSrc, (res.messages && res.messages[0] && res.messages[0].message) || Tiger.t('connected'), { type:'success' });
                      if (searchEl && typeof runSearch === 'function'){ runSearch(true); }   // pull the new source into Browse
                  } else {
                      (res.messages||[]).forEach(function(m){ TigerDOM.notify(fbSrc, m.message, { type:m.class }); });
                  }
              }).catch(function(){ TigerDOM.notify(fbSrc, Tiger.t('networkErrorShort'), { type:'error' }); });
        });
    }
});
