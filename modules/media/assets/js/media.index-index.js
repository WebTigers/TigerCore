// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * media.index-index.js
 *
 * Media Library — a drag-drop uploader over two views of the same /api data
 * (Media_Service_Media::datatable): a DataTables List and a vanilla CSS-grid Portfolio. Shared
 * search + type filter; the grid adds a size selector and opens images in TigerLightbox.
 *
 * Registered by the view with $this->pageScript(); the view owns the markup, this owns the
 * behavior. Localized strings arrive through the $this->i18n() carrier (Tiger.t).
 */
var MEDIA_CFG          = document.getElementById('media-config');
var MEDIA_CLIENT_THUMB = MEDIA_CFG.getAttribute('data-client-thumb') === '1';
var MEDIA_THUMB_PX     = parseInt(MEDIA_CFG.getAttribute('data-thumb-px'), 10) || 200;
var PDFJS_URL          = MEDIA_CFG.getAttribute('data-pdfjs') || '';
var PDFJS_WORKER       = MEDIA_CFG.getAttribute('data-pdfjs-worker') || '';
// The media write token the view renders (TIGER-528) — every update / delete / copyToLibrary posts it.
function mediaCsrf() { var el = document.querySelector('#media-csrf [name="_csrf"]'); return el ? el.value : ''; }
document.addEventListener('DOMContentLoaded', function () {
    var $ = jQuery, esc = tigerDataTable.esc;
    var KIND_ICON = { image:'fa-image', pdf:'fa-file-pdf', document:'fa-file-lines', video:'fa-film', audio:'fa-music', archive:'fa-file-zipper', other:'fa-file' };
    var TILE_PX   = { thumbnail:120, small:168, medium:240, large:336 };
    function human(n){ n=+n||0; var u=['B','KB','MB','GB']; var i=0; while(n>=1024&&i<u.length-1){n/=1024;i++;} return (i?n.toFixed(1):n)+' '+u[i]; }
    function icon(k){ return '<i class="fa-solid '+(KIND_ICON[k]||'fa-file')+'"></i>'; }
    // The data-* an Edit button carries so the shared modal can prefill without a round-trip.
    function editAttrs(row){
        return 'data-media-edit="'+esc(row.media_id)+'"'
             + ' data-title="'+esc(row.title||'')+'"'
             + ' data-caption="'+esc(row.caption||'')+'"'
             + ' data-alt="'+esc(row.alt_text||'')+'"'
             + ' data-description="'+esc(row.description||'')+'"'
             + ' data-vis="'+esc(row.visibility||'public')+'"'
             + ' data-filename="'+esc(row.filename||'')+'"'
             + ' data-can-delete="'+(row.can_delete?1:0)+'"';
    }

    var mode = 'list';
    var searchEl = document.getElementById('media-search'), kindEl = document.getElementById('media-kind'),
        sizeEl = document.getElementById('media-size'), grid = document.getElementById('media-grid');

    // ---------- List (DataTables) ----------
    function imgAnchor(row, imgSrc, cls){
        return '<a href="'+esc(row.large||row.url)+'" data-tiger-lightbox="media" data-type="image" data-caption="'+esc(row.title||row.filename||'')+'">'
             + '<img src="'+esc(imgSrc)+'" alt="'+esc(row.alt_text||row.filename||'')+'" '+cls+'></a>';
    }
    var table = tigerDataTable('#media-table', {
        service: { module:'media', service:'media', action:'datatable' },
        order: [[1,'desc']],
        layout: { topEnd: null },   // drop DataTables' built-in search — the shared search header drives it
        extraData: function(){ return { kind: kindEl.value, sources: currentSources() }; },
        columns: [
            { data:null, orderable:false, className:'text-center', render:function(t,type,row){
                if (row.kind==='image' && (row.small||row.thumb)) { return imgAnchor(row, row.small||row.thumb, 'class="rounded" style="max-width:180px;max-height:180px;width:auto;height:auto;object-fit:contain;cursor:zoom-in;"'); }
                return '<span class="d-inline-flex align-items-center justify-content-center rounded bg-body-secondary text-body-secondary" style="width:64px;height:64px;">'+icon(row.kind)+'</span>'; } },
            { data:'filename', render:function(t,type,row){ if(type!=='display')return t;
                return '<div class="fw-semibold text-truncate" style="max-width:340px;">'+esc(row.filename||row.title||'(file)')+'</div>'
                     + (row.is_static
                         ? '<div class="small text-body-secondary text-truncate" style="max-width:340px;"><i class="fa-solid fa-palette me-1"></i>'+esc(row.source_name||'Theme')+' · read-only</div>'
                         : (row.title && row.title!==row.filename ? '<div class="small text-body-secondary text-truncate" style="max-width:340px;">'+esc(row.title)+'</div>' : '')); } },
            { data:'kind', render:function(t,type){ return type!=='display'?t:'<span class="badge text-bg-light">'+icon(t)+' '+esc(t)+'</span>'; } },
            { data:'file_size', render:function(t,type){ return type!=='display'?t:human(t); } },
            { data:null, orderable:false, searchable:false, className:'text-body-secondary text-nowrap', render:function(t,type,row){
                return (row.width && row.height) ? (row.width+' &times; '+row.height) : '<span class="text-body-secondary">—</span>'; } },
            { data:'visibility', render:function(t,type){ return type!=='display'?t:'<span class="badge text-bg-'+(t==='public'?'success':'secondary')+'">'+esc(t)+'</span>'; } },
            { data:null, orderable:false, searchable:false, className:'text-end text-nowrap', render:function(t,type,row){
                var h = '<a href="'+esc(row.url)+'" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Open" aria-label="Open"><i class="fa-solid fa-up-right-from-square"></i></a> ';
                h += '<button type="button" class="btn btn-sm btn-outline-secondary" data-media-copy="'+esc(row.url)+'" title="Copy URL" aria-label="Copy URL"><i class="fa-solid fa-link"></i></button> ';
                // Static (module-shipped) media is read-only: offer Copy-to-library instead of Edit/Delete.
                if (row.is_static) {
                    h += '<button type="button" class="btn btn-sm '+(row.in_library?'btn-outline-success':'btn-outline-primary')+'" data-media-copy-lib="'+esc(row.media_id)+'"'+(row.in_library?' disabled':'')+' title="'+(row.in_library?'Already in your library':'Copy to media library')+'"><i class="fa-solid '+(row.in_library?'fa-check':'fa-download')+'"></i></button>';
                    return h;
                }
                h += '<button type="button" class="btn btn-sm btn-outline-secondary" '+editAttrs(row)+' title="Edit" aria-label="Edit"><i class="fa-solid fa-pen"></i></button>';
                if (row.can_delete) { h += ' <button type="button" class="btn btn-sm btn-outline-danger" data-media-delete="'+esc(row.media_id)+'" title="Delete" aria-label="Delete"><i class="fa-solid fa-trash"></i></button>'; }
                return h; } }
        ]
    });

    // ---------- Grid (vanilla) ----------
    var gRows = [], gOffset = 0, gTotal = 0, GLEN = 60, gBusy = false;
    function variantSrc(row){ var m={thumbnail:'thumb',small:'small',medium:'medium',large:'large'}; return row[m[sizeEl.value]] || row.thumb || row.url; }
    // A static (module/theme-shipped) image shows a Copy-to-library control + an origin badge; a managed
    // item shows the Edit pen. Static media is read-only (a file the module owns), so no edit/delete on it.
    function copyBtn(row){ return '<button class="media-tile-copy" data-media-copy-lib="'+esc(row.media_id)+'"'
        +(row.in_library?' disabled title="Already in your library"':' title="Copy to media library"')
        +'><i class="fa-solid '+(row.in_library?'fa-check':'fa-download')+'"></i></button>'; }
    function tile(row){
        var ctl  = row.is_static ? copyBtn(row)
                 : '<button class="media-tile-edit" '+editAttrs(row)+' title="Edit" aria-label="Edit"><i class="fa-solid fa-pen"></i></button>';
        var badge = row.is_static ? '<span class="media-tile-badge" title="Shipped by '+esc(row.source_name||'a theme')+' — read-only">'+esc(row.source_name||'Theme')+'</span>' : '';
        var name = '<div class="media-tile-name" title="'+esc(row.filename||'')+'">'+esc(row.title||row.filename||'')+'</div>';
        var cls  = 'media-tile'+(row.is_static?' media-tile-static':'');
        if (row.kind==='image'){
            return '<div class="'+cls+'" data-media-id="'+esc(row.media_id)+'">'
                 + '<a href="'+esc(row.large||row.url)+'" data-tiger-lightbox="media" data-type="image" data-caption="'+esc(row.title||row.filename||'')+'">'
                 + '<img src="'+esc(variantSrc(row))+'" loading="lazy" alt="'+esc(row.alt_text||row.filename||'')+'"></a>'+ctl+badge+name+'</div>';
        }
        if (row.kind==='pdf'){
            // Icon now; pdf.js paints the first page into this anchor after render (opens in the lightbox).
            return '<div class="'+cls+'" data-media-id="'+esc(row.media_id)+'">'
                 + '<a href="'+esc(row.url)+'" data-tiger-lightbox="media" data-type="pdf" data-caption="'+esc(row.title||row.filename||'')+'" class="media-tile-icon" data-pdf-src="'+esc(row.url)+'">'+icon('pdf')+'<span class="small text-uppercase">pdf</span></a>'+ctl+badge+name+'</div>';
        }
        return '<div class="'+cls+'" data-media-id="'+esc(row.media_id)+'">'
             + '<a href="'+esc(row.url)+'" target="_blank" rel="noopener" class="media-tile-icon">'+icon(row.kind)+'<span class="small text-uppercase">'+esc(row.extension||row.kind)+'</span></a>'+ctl+badge+name+'</div>';
    }
    function renderGrid(){
        grid.style.setProperty('--tile', (TILE_PX[sizeEl.value]||168)+'px');
        grid.innerHTML = gRows.map(tile).join('');
        document.getElementById('media-grid-empty').hidden = gRows.length > 0;
        document.getElementById('media-more').hidden = gRows.length >= gTotal;
        renderPdfPreviews();
    }

    // Lazy pdf.js: load once (only when a PDF needs a preview), render each PDF's first
    // page into its tile (the icon stays until the canvas paints).
    var _pdfjs = null;
    function loadPdfjs(){
        if (!_pdfjs) {
            _pdfjs = import(PDFJS_URL).then(function(lib){ lib.GlobalWorkerOptions.workerSrc = PDFJS_WORKER; return lib; });
        }
        return _pdfjs;
    }
    function renderPdfPreviews(){
        grid.querySelectorAll('[data-pdf-src]:not([data-pdf-done])').forEach(function(el){
            el.setAttribute('data-pdf-done', '1');
            var url = el.getAttribute('data-pdf-src');
            loadPdfjs()
                .then(function(lib){ return lib.getDocument(url).promise; })
                .then(function(pdf){ return pdf.getPage(1); })
                .then(function(page){
                    var box = el.clientWidth || (TILE_PX[sizeEl.value] || 168);
                    var vp  = page.getViewport({ scale: box / page.getViewport({ scale: 1 }).width });
                    var canvas = document.createElement('canvas');
                    canvas.width = Math.ceil(vp.width); canvas.height = Math.ceil(vp.height);
                    canvas.style.width = '100%'; canvas.style.height = '100%'; canvas.style.objectFit = 'cover'; canvas.style.background = '#fff';
                    return page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise
                        .then(function(){ el.innerHTML = ''; el.appendChild(canvas); });
                })
                .catch(function(){ /* keep the icon on any failure */ });
        });
    }
    function gridFetch(reset){
        if (gBusy) { return; }
        gBusy = true;
        if (reset) { gOffset = 0; gRows = []; }
        var body = new URLSearchParams({ module:'media', service:'media', method:'datatable', draw:1, start:gOffset, length:GLEN });
        body.set('search[value]', searchEl.value); body.set('kind', kindEl.value); body.set('sources', currentSources());
        fetch('/api', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'}, body:body })
            .then(function(r){ return r.json(); })
            .then(function(res){
                gBusy = false;
                if (!res || res.result!==1 || !res.data) { return; }
                gTotal = res.data.recordsFiltered || 0;
                gRows = gRows.concat(res.data.data || []);
                gOffset = gRows.length;
                renderGrid();
            }).catch(function(){ gBusy = false; });
    }
    document.getElementById('media-more').addEventListener('click', function(){ gridFetch(false); });
    sizeEl.addEventListener('change', renderGrid);   // variant + tile-size swap, no refetch

    // ---------- shared toolbar + view toggle ----------
    function refresh(){ if (mode==='grid') { gridFetch(true); } else { table.ajax.reload(null,false); } }
    var t;
    searchEl.addEventListener('input', function(){ clearTimeout(t); t=setTimeout(function(){ if(mode==='grid') gridFetch(true); else table.search(searchEl.value).draw(); }, 250); });
    kindEl.addEventListener('change', function(){ if(mode==='grid') gridFetch(true); else table.ajax.reload(); });

    // ---------- source filter (Uploads + each active module's static media) ----------
    // The `sources` param: '' when everything is checked (no filter), 'none' when nothing is, else a
    // comma list of the checked source keys ('uploads' + module slugs).
    function currentSources(){
        var boxes = Array.prototype.slice.call(document.querySelectorAll('.media-src'));
        if (!boxes.length) { return ''; }
        var on = boxes.filter(function(b){ return b.checked; });
        if (on.length === boxes.length) { return ''; }
        if (on.length === 0) { return 'none'; }
        return on.map(function(b){ return b.value; }).join(',');
    }
    var srcAll = document.getElementById('media-src-all');
    if (srcAll) {
        var srcBoxes = Array.prototype.slice.call(document.querySelectorAll('.media-src'));
        srcBoxes.forEach(function(b){ b.addEventListener('change', function(){
            srcAll.checked = srcBoxes.every(function(x){ return x.checked; });
            refresh();
        }); });
        srcAll.addEventListener('change', function(){
            var on = srcAll.checked; srcBoxes.forEach(function(b){ b.checked = on; });
            refresh();
        });
    }

    function setMode(m){
        mode = m;
        document.getElementById('media-list').hidden = (m==='grid');
        document.getElementById('media-grid-wrap').hidden = (m!=='grid');
        document.getElementById('media-size-wrap').hidden = (m!=='grid');
        document.getElementById('media-view-list').classList.toggle('active', m==='list');
        document.getElementById('media-view-grid').classList.toggle('active', m==='grid');
        if (m==='grid') { gridFetch(true); }
    }
    document.getElementById('media-view-list').addEventListener('click', function(){ setMode('list'); });
    document.getElementById('media-view-grid').addEventListener('click', function(){ setMode('grid'); });

    // ---------- edit (shared modal — delegated, works in both views) ----------
    var editModalEl = document.getElementById('media-edit-modal');
    var editModal   = (editModalEl && window.bootstrap) ? new bootstrap.Modal(editModalEl) : null;
    var editFb      = document.getElementById('media-edit-feedback');
    var editId      = null;

    document.addEventListener('click', function(e){
        var b = e.target.closest('[data-media-edit]');
        if (!b) { return; }
        editId = b.getAttribute('data-media-edit');
        document.getElementById('media-edit-title').value   = b.getAttribute('data-title') || '';
        document.getElementById('media-edit-caption').value = b.getAttribute('data-caption') || '';
        document.getElementById('media-edit-alt').value     = b.getAttribute('data-alt') || '';
        document.getElementById('media-edit-description').value = b.getAttribute('data-description') || '';
        document.getElementById('media-edit-vis').value     = b.getAttribute('data-vis') || 'public';
        document.getElementById('media-edit-name').textContent = b.getAttribute('data-filename') || '';
        document.getElementById('media-edit-delete').hidden = b.getAttribute('data-can-delete') !== '1';
        editFb.innerHTML = '';
        if (editModal) { editModal.show(); }
    });

    document.getElementById('media-edit-save').addEventListener('click', function(){
        if (!editId) { return; }
        var body = new URLSearchParams({ module:'media', service:'media', method:'update', media_id:editId,
            title:      document.getElementById('media-edit-title').value,
            caption:    document.getElementById('media-edit-caption').value,
            alt_text:   document.getElementById('media-edit-alt').value,
            description: document.getElementById('media-edit-description').value,
            visibility: document.getElementById('media-edit-vis').value,
            _csrf:      mediaCsrf() });
        TigerButton.run(this, function(){
            return fetch('/api', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'}, body:body }).then(function(r){ return r.json(); });
        }).then(function(res){
            if (res && res.result===1) { if (editModal) { editModal.hide(); } TigerDOM.toast(Tiger.t('mediaUpdated'), { type:'success' }); refresh(); return; }
            editFb.innerHTML=''; ((res&&res.messages)||[]).forEach(function(m){ TigerDOM.notify(editFb, m.message, { type:m.class }); });
        }).catch(function(){ TigerDOM.notify(editFb, Tiger.t('networkError'), { type:'error' }); });
    });

    function deleteMedia(id, btn, before){
        if (!id) { return; }
        TigerModal.confirm({ body: Tiger.t('confirmDeleteFile'), variant: 'danger' }).then(function(ok){
            if (!ok) { return; }
            TigerButton.run(btn, function(){
                return fetch('/api', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'}, body:new URLSearchParams({ module:'media', service:'media', method:'delete', media_id:id, _csrf:mediaCsrf() }) }).then(function(r){ return r.json(); });
            }).then(function(res){
                if (before) { before(); }
                if (res && res.result===1) { TigerDOM.toast(Tiger.t('fileDeleted'), { type:'success' }); }
                else { (res && res.messages || []).forEach(function(m){ TigerDOM.toast(m.message, { type: m.class || 'error' }); }); }
                refresh();
            }).catch(function(){ refresh(); });
        });
    }
    // In-modal delete (both views) …
    document.getElementById('media-edit-delete').addEventListener('click', function(){
        deleteMedia(editId, this, function(){ if (editModal) { editModal.hide(); } });
    });
    // … plus a one-click delete straight from the table Actions (convenience for the list view).
    document.addEventListener('click', function(e){
        var b = e.target.closest('[data-media-delete]');
        if (b) { deleteMedia(b.getAttribute('data-media-delete'), b); }
    });

    // ---------- copy URL to clipboard (delegated) — a brief "Copied!" popper over the button ----------
    function copyText(text){
        if (navigator.clipboard && navigator.clipboard.writeText) { return navigator.clipboard.writeText(text); }
        return new Promise(function(resolve, reject){                       // fallback for insecure/legacy contexts
            try { var ta=document.createElement('textarea'); ta.value=text; ta.style.position='fixed'; ta.style.top='-9999px';
                document.body.appendChild(ta); ta.focus(); ta.select(); var ok=document.execCommand('copy'); document.body.removeChild(ta);
                ok ? resolve() : reject(new Error('copy failed')); } catch(err){ reject(err); }
        });
    }
    function copiedPopper(btn){
        var pop=document.createElement('div'); pop.className='media-copied-pop'; pop.textContent=Tiger.t('copied');
        document.body.appendChild(pop);
        var r=btn.getBoundingClientRect();
        pop.style.left=(r.left + r.width/2 + window.scrollX)+'px';
        pop.style.top =(r.top + window.scrollY)+'px';
        requestAnimationFrame(function(){ pop.classList.add('show'); });
        setTimeout(function(){ pop.classList.remove('show'); setTimeout(function(){ if(pop.parentNode){ pop.parentNode.removeChild(pop); } }, 200); }, 1000);
    }
    document.addEventListener('click', function(e){
        var b = e.target.closest('[data-media-copy]');
        if (!b) { return; }
        var url = b.getAttribute('data-media-copy') || '';
        if (url.charAt(0)==='/') { url = window.location.origin + url; }   // share an absolute URL
        copyText(url).then(function(){
            var i=b.querySelector('i'), old=i?i.className:'';
            if(i){ i.className='fa-solid fa-check text-success'; setTimeout(function(){ i.className=old; }, 1000); }
            copiedPopper(b);
        }).catch(function(){ TigerDOM.toast(Tiger.t('copyFailed'), { type:'error' }); });
    });

    // ---------- copy a STATIC (module/theme-shipped) image into the managed Library (delegated) ----------
    // Deliberate, one-click: the file is copied to managed media (a real row) and the view refreshes, so
    // the static tile and its new managed copy both show (idempotent — a second click won't duplicate it).
    document.addEventListener('click', function(e){
        var b = e.target.closest('[data-media-copy-lib]');
        if (!b || b.disabled) { return; }
        TigerButton.run(b, function(){
            return fetch('/api', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'},
                body:new URLSearchParams({ module:'media', service:'media', method:'copyToLibrary', media_id:b.getAttribute('data-media-copy-lib'), _csrf:mediaCsrf() }) })
                .then(function(r){ return r.json(); });
        }).then(function(res){
            if (res && res.result===1) { TigerDOM.toast((res.data&&res.data.existing)?Tiger.t('alreadyInLibrary'):Tiger.t('copiedToLibrary'), { type:'success' }); refresh(); return; }
            ((res&&res.messages)||[]).forEach(function(m){ TigerDOM.toast(m.message, { type:m.class }); });
        }).catch(function(){ TigerDOM.toast(Tiger.t('networkError'), { type:'error' }); });
    });

    // ---------- upload (TigerUpload engine → BOTH views as independent subscribers) ----------
    // One upload event, broadcast to: (1) the List renderer — temp <tr>s with a thumb + bar;
    // (2) the Portfolio renderer — larger tiles with a bar; (3) a coordinator that toasts errors
    // and reconciles each view with the server-canonical rows on batch end. Same engine, three views.
    var input = document.getElementById('media-input'),
        visEl = document.getElementById('media-vis'), listBody = document.querySelector('#media-table tbody');
    function kindOfMime(t){ t=t||'';
        if (/^image\//.test(t)) { return 'image'; } if (t==='application/pdf') { return 'pdf'; }
        if (/^video\//.test(t)) { return 'video'; } if (/^audio\//.test(t)) { return 'audio'; }
        if (/(zip|compressed|tar|rar|7z)/.test(t)) { return 'archive'; }
        if (/^text\/|word|excel|powerpoint|officedocument|opendocument/.test(t)) { return 'document'; }
        return 'other'; }

    // Client-side thumbnail (downscaled JPEG) — kept from the previous uploader, now fed through the
    // engine's prepare() hook so the engine owns transport while the app owns the extra field.
    function makeThumb(file, maxEdge){
        return new Promise(function(resolve){
            if (!/^image\//.test(file.type) || /svg/.test(file.type)) { resolve(null); return; }
            var img = new Image(), url = URL.createObjectURL(file);
            img.onload = function(){
                var s = Math.min(1, maxEdge/Math.max(img.width,img.height));
                var w = Math.max(1,Math.round(img.width*s)), h = Math.max(1,Math.round(img.height*s));
                var c = document.createElement('canvas'); c.width=w; c.height=h; c.getContext('2d').drawImage(img,0,0,w,h);
                URL.revokeObjectURL(url); c.toBlob(function(b){ resolve(b); }, 'image/jpeg', 0.9);
            };
            img.onerror = function(){ URL.revokeObjectURL(url); resolve(null); };
            img.src = url;
        });
    }

    if (window.TigerUpload) {
        var up = TigerUpload.create({
            url: '/api', field: 'file', auto: true, concurrency: 3,
            params: { module: 'media', service: 'media', method: 'upload' },
            prepare: function (item, fd) {
                fd.set('visibility', visEl.value);                       // dynamic — read at send time
                fd.set('_csrf', mediaCsrf());                            // the media write token (TIGER-581)
                if (MEDIA_CLIENT_THUMB && item.isImage) {
                    return makeThumb(item.file, MEDIA_THUMB_PX).then(function (blob) { if (blob) { fd.append('thumbnail', blob, 'thumb.jpg'); } });
                }
            }
        });
        up.fromInput(input);
        up.dropOnWindow({ label: 'Drop to upload', sublabel: 'images · video · PDFs · documents · archives' });
        document.getElementById('media-browse').addEventListener('click', function () { input.click(); });

        // Subscriber #1 — LIST view: a temp table row with a thumbnail cell + a progress bar.
        var listRows = {};
        up.subscribe({
            onAdd: function (item) {
                var tr = document.createElement('tr'); tr.className = 'media-uploading';
                var thumb = item.previewUrl
                    ? '<img src="' + item.previewUrl + '" alt="" class="rounded" style="width:48px;height:48px;object-fit:cover;">'
                    : '<span class="d-inline-flex align-items-center justify-content-center rounded bg-body-secondary text-body-secondary" style="width:48px;height:48px;">' + icon(kindOfMime(item.type)) + '</span>';
                tr.innerHTML =
                    '<td class="text-center">' + thumb + '</td>' +
                    '<td><div class="fw-semibold text-truncate" style="max-width:340px;">' + esc(item.name) + '</div>' +
                        '<div class="progress mt-1" style="height:5px;"><div class="progress-bar progress-bar-striped progress-bar-animated" style="width:0%"></div></div></td>' +
                    '<td><span class="badge text-bg-info-subtle text-info-emphasis">Uploading…</span></td>' +
                    '<td class="text-body-secondary">' + human(item.size) + '</td><td></td>' +
                    '<td class="text-end"><span class="spinner-border spinner-border-sm text-secondary" role="status" aria-hidden="true"></span></td>';
                if (listBody) { listBody.insertBefore(tr, listBody.firstChild); }
                listRows[item.id] = tr;
            },
            onProgress: function (item) { var tr = listRows[item.id]; if (tr) { tr.querySelector('.progress-bar').style.width = item.percent + '%'; } },
            onSuccess: function (item) { var tr = listRows[item.id]; if (!tr) { return; }
                var b = tr.querySelector('.progress-bar'); b.style.width = '100%'; b.classList.remove('progress-bar-animated'); b.classList.add('bg-success');
                var badge = tr.querySelector('.badge'); badge.className = 'badge text-bg-success'; badge.textContent = 'Done';
                tr.querySelector('td:last-child').innerHTML = '<i class="fa-solid fa-circle-check text-success"></i>'; },
            onError: function (item) { var tr = listRows[item.id]; if (!tr) { return; }
                tr.classList.add('table-danger');
                var b = tr.querySelector('.progress-bar'); if (b) { b.classList.remove('progress-bar-animated'); b.classList.add('bg-danger'); }
                tr.querySelector('td:nth-child(3)').innerHTML = '<span class="small text-danger">' + esc(item.error || 'Failed') + '</span>';
                tr.querySelector('td:last-child').innerHTML = ''; }
        });

        // Subscriber #2 — PORTFOLIO view: a larger tile with a thumbnail + a progress bar overlay.
        var gridTiles = {};
        up.subscribe({
            onAdd: function (item) {
                var d = document.createElement('div'); d.className = 'media-tile media-uploading'; d.style.position = 'relative';
                var pic = item.previewUrl
                    ? '<img src="' + item.previewUrl + '" alt="" style="width:100%;height:auto;display:block;border-radius:8px;">'
                    : '<div class="media-tile-icon">' + icon(kindOfMime(item.type)) + '<span class="small text-uppercase">' + esc((item.name.split('.').pop() || '').slice(0, 4)) + '</span></div>';
                d.innerHTML = pic +
                    '<div class="progress" style="position:absolute;left:6px;right:6px;bottom:26px;height:5px;"><div class="progress-bar progress-bar-striped progress-bar-animated" style="width:0%"></div></div>' +
                    '<div class="media-tile-name">' + esc(item.name) + '</div>';
                grid.insertBefore(d, grid.firstChild);
                document.getElementById('media-grid-empty').hidden = true;
                gridTiles[item.id] = d;
            },
            onProgress: function (item) { var d = gridTiles[item.id]; if (d) { d.querySelector('.progress-bar').style.width = item.percent + '%'; } },
            onSuccess: function (item) { var d = gridTiles[item.id]; if (!d) { return; }
                var b = d.querySelector('.progress-bar'); b.style.width = '100%'; b.classList.remove('progress-bar-animated'); b.classList.add('bg-success'); },
            onError: function (item) { var d = gridTiles[item.id]; if (!d) { return; }
                d.classList.add('border', 'border-danger');
                var b = d.querySelector('.progress-bar'); if (b) { b.classList.remove('progress-bar-animated'); b.classList.add('bg-danger'); } }
        });

        // Subscriber #3 — coordinator: user-facing messages + reconcile each view with the server on
        // batch end (temp rows/tiles are optimistic; the reload swaps in the real, id'd rows).
        var upErrors = [];
        up.subscribe({
            onReject: function (info) { TigerDOM.toast('“' + info.name + '” — ' + info.error, { type: 'alert' }); },
            onError:  function (item) { upErrors.push(item.name + ' — ' + (item.error || 'failed')); },
            onComplete: function () {
                table.ajax.reload(null, false);                          // list: temp rows → real rows
                if (mode === 'grid') { gridFetch(true); }                // grid (if open): temp tiles → real tiles
                if (upErrors.length) { TigerDOM.toast(upErrors.length + ' file' + (upErrors.length > 1 ? 's' : '') + ' failed: ' + upErrors.join('; '), { type: 'error' }); upErrors = []; }
            }
        });
    }
});
