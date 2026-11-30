<style>
/* Espace particulier Go Exploria — charte : Montserrat, marine #1a2942, or #d4af37, bleu #1a73e8 */
:root{
  --gx-navy:#1a2942;--gx-navy-2:#24385a;--gx-gold:#d4af37;--gx-gold-2:#f0c14b;--gx-blue:#1a73e8;
  --gx-ink:#0d1b2e;--gx-muted:#5b6b82;--gx-line:#e3e9f2;--gx-bg:#f4f7fb;--gx-card:#fff;
  --gx-ok:#1e8e5a;--gx-err:#c62828;--gx-warn:#b26a00;--gx-radius:14px;--gx-shadow:0 10px 30px rgba(13,27,46,.08);
}
*{box-sizing:border-box}
body.gx{margin:0;font-family:'Montserrat',system-ui,-apple-system,'Segoe UI',sans-serif;color:var(--gx-ink);background:var(--gx-bg);font-size:15px;line-height:1.55}
.gx a{color:var(--gx-blue);text-decoration:none}.gx a:hover{text-decoration:underline}
.gx h1,.gx h2,.gx h3{line-height:1.25;margin:0 0 .5em;color:var(--gx-navy)}
.gx img{max-width:100%}
.gx-sr{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
:focus-visible{outline:3px solid var(--gx-gold);outline-offset:2px}

/* Boutons & champs */
.gx-btn{display:inline-flex;align-items:center;justify-content:center;gap:.5em;padding:.72em 1.3em;border-radius:10px;border:1px solid transparent;font:600 .95rem 'Montserrat',sans-serif;cursor:pointer;text-decoration:none!important;transition:.15s;white-space:nowrap}
.gx-btn-primary{background:var(--gx-navy);color:#fff}.gx-btn-primary:hover{background:var(--gx-navy-2)}
.gx-btn-gold{background:var(--gx-gold);color:var(--gx-navy)}.gx-btn-gold:hover{background:var(--gx-gold-2)}
.gx-btn-light{background:#fff;color:var(--gx-navy);border-color:var(--gx-line)}.gx-btn-light:hover{border-color:var(--gx-navy)}
.gx-btn-danger{background:#fff;color:var(--gx-err);border-color:#f1c6c6}.gx-btn-danger:hover{background:#fdecec}
.gx-btn-sm{padding:.45em .85em;font-size:.82rem}.gx-btn-block{width:100%}
.gx-btn[disabled]{opacity:.55;cursor:not-allowed}
.gx-field{margin-bottom:1rem}
.gx-label{display:block;font-weight:600;font-size:.86rem;margin-bottom:.35rem;color:var(--gx-navy)}
.gx-label small{font-weight:500;color:var(--gx-muted)}
.gx-input,.gx-select,.gx-textarea{width:100%;padding:.72em .9em;border:1.5px solid var(--gx-line);border-radius:10px;font:500 .95rem 'Montserrat',sans-serif;background:#fff;color:var(--gx-ink);transition:border-color .15s}
.gx-input:focus,.gx-select:focus,.gx-textarea:focus{border-color:var(--gx-blue);outline:none;box-shadow:0 0 0 3px rgba(26,115,232,.12)}
.gx-textarea{min-height:110px;resize:vertical}
.gx-error{color:var(--gx-err);font-size:.8rem;margin-top:.3rem}
.gx-input.is-invalid,.gx-select.is-invalid,.gx-textarea.is-invalid{border-color:var(--gx-err)}
.gx-hint{color:var(--gx-muted);font-size:.8rem;margin-top:.3rem}
.gx-row{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
@media(max-width:640px){.gx-row{grid-template-columns:1fr}}
.gx-check{display:flex;gap:.65rem;align-items:flex-start;font-size:.9rem;cursor:pointer}
.gx-check input{margin-top:.2rem;width:18px;height:18px;accent-color:var(--gx-navy)}

/* Alertes */
.gx-alert{padding:.85em 1em;border-radius:10px;margin-bottom:1rem;font-size:.9rem;display:flex;gap:.6rem;align-items:flex-start}
.gx-alert-ok{background:#e8f6ef;color:#145c3b;border:1px solid #bfe6d1}
.gx-alert-err{background:#fdecec;color:#8e1c1c;border:1px solid #f4c4c4}
.gx-alert-info{background:#eaf2ff;color:#123e7c;border:1px solid #c6dafc}
.gx-alert-warn{background:#fff6e5;color:#7a4a00;border:1px solid #f6dca6}

/* Cartes */
.gx-card{background:var(--gx-card);border:1px solid var(--gx-line);border-radius:var(--gx-radius);box-shadow:var(--gx-shadow);padding:1.4rem}
.gx-card-head{display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:1rem;flex-wrap:wrap}
.gx-card-head h2{font-size:1.1rem;margin:0}
.gx-badge{display:inline-flex;align-items:center;gap:.3em;padding:.2em .65em;border-radius:999px;font-size:.74rem;font-weight:700;background:#eef2f8;color:var(--gx-navy)}
.gx-badge-ok{background:#e3f5ec;color:#14663f}.gx-badge-draft{background:#fff3dc;color:#8a5600}.gx-badge-private{background:#f1e8fb;color:#5b2a8c}
.gx-empty{text-align:center;padding:2.5rem 1rem;color:var(--gx-muted)}
.gx-empty i{font-size:2rem;color:var(--gx-gold);margin-bottom:.6rem;display:block}

/* ========== Inscription ========== */
.gx-auth{min-height:100vh;display:grid;grid-template-columns:minmax(320px,44%) 1fr}
.gx-auth-aside{position:relative;background:radial-gradient(1200px 600px at -10% -10%,#2c4a78 0,transparent 60%),linear-gradient(160deg,#13213a,#1a2942 55%,#0f1a2d);color:#e9eef7;padding:2.2rem 2.4rem;display:flex;flex-direction:column;overflow:hidden}
.gx-auth-aside .gx-logo img{height:100px;width:auto;background:#fff;border-radius:14px;padding:8px 14px}
.gx-auth-aside h1{color:#fff;font-size:clamp(1.5rem,2.4vw,2.1rem);margin:2rem 0 .6rem}
.gx-auth-aside h1 span{color:var(--gx-gold)}
.gx-auth-aside p.lead{color:#c3cee0;max-width:30rem}
.gx-auth-art{margin-top:auto;padding-top:1.5rem}
.gx-auth-art svg{width:100%;height:auto;max-height:360px}
.gx-pillars{display:grid;grid-template-columns:repeat(2,1fr);gap:.7rem;margin-top:1.4rem;max-width:30rem}
.gx-pillar{display:flex;gap:.55rem;align-items:center;font-size:.84rem;color:#dbe3f0}
.gx-pillar i{width:30px;height:30px;border-radius:8px;background:rgba(212,175,55,.16);color:var(--gx-gold);display:grid;place-items:center;flex:none}
.gx-auth-main{display:flex;flex-direction:column;align-items:center;padding:2rem 1.2rem 3rem;background:var(--gx-bg)}
.gx-auth-top{width:100%;max-width:640px;display:flex;justify-content:space-between;align-items:center;margin-bottom:1.2rem;font-size:.88rem}
.gx-auth-card{width:100%;max-width:640px}
.gx-auth-card h2{font-size:1.45rem}
.gx-auth-card .sub{color:var(--gx-muted);margin:-.2rem 0 1.3rem}
.gx-steps{display:flex;gap:.35rem;margin:0 0 1.6rem;padding:0;list-style:none;counter-reset:s}
.gx-steps li{flex:1;min-width:0}
.gx-steps .bar{height:6px;border-radius:99px;background:#dde4ef;display:block}
.gx-steps li.done .bar{background:var(--gx-navy)}.gx-steps li.current .bar{background:var(--gx-gold)}
.gx-steps .lbl{display:block;font-size:.68rem;font-weight:600;color:var(--gx-muted);margin-top:.35rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gx-steps li.current .lbl{color:var(--gx-navy)}
.gx-steps a.lbl{color:var(--gx-blue)}
.gx-step-count{font-size:.8rem;font-weight:700;color:var(--gx-gold);letter-spacing:.06em;text-transform:uppercase}
.gx-actions{display:flex;justify-content:space-between;gap:.8rem;margin-top:1.4rem;flex-wrap:wrap}
.gx-divider{display:flex;align-items:center;gap:.8rem;color:var(--gx-muted);font-size:.8rem;margin:1.2rem 0}
.gx-divider:before,.gx-divider:after{content:"";flex:1;border-top:1px solid var(--gx-line)}
.gx-google{display:flex;align-items:center;justify-content:center;gap:.7rem;width:100%;padding:.75em;border:1.5px solid var(--gx-line);border-radius:10px;background:#fff;font:600 .95rem 'Montserrat',sans-serif;color:var(--gx-ink)!important;text-decoration:none!important}
.gx-google:hover{border-color:var(--gx-navy)}
.gx-choice{display:grid;grid-template-columns:repeat(2,1fr);gap:.8rem}
@media(max-width:560px){.gx-choice{grid-template-columns:1fr}}
.gx-choice label{position:relative;display:flex;gap:.8rem;padding:1rem;border:1.5px solid var(--gx-line);border-radius:12px;background:#fff;cursor:pointer;transition:.15s}
.gx-choice label:hover{border-color:#b9c6da}
.gx-choice input{position:absolute;opacity:0}
.gx-choice input:checked+.gx-choice-body{color:var(--gx-navy)}
.gx-choice label:has(input:checked){border-color:var(--gx-navy);box-shadow:0 0 0 3px rgba(26,41,66,.1)}
.gx-choice label:has(input:focus-visible){outline:3px solid var(--gx-gold)}
.gx-choice .ic{width:40px;height:40px;border-radius:10px;background:#eef2f8;color:var(--gx-navy);display:grid;place-items:center;flex:none}
.gx-choice strong{display:block;font-size:.95rem}
.gx-choice small{color:var(--gx-muted);font-size:.8rem}
.gx-choice label.is-disabled{opacity:.6;cursor:not-allowed;background:#f7f9fc}
.gx-soon{position:absolute;top:.6rem;right:.6rem;font-size:.66rem;font-weight:700;background:#fff3dc;color:#8a5600;border-radius:99px;padding:.15em .55em}
.gx-avatar-pick{display:flex;align-items:center;gap:1rem}
.gx-avatar-prev{width:72px;height:72px;border-radius:50%;background:#e8edf5 center/cover no-repeat;display:grid;place-items:center;color:var(--gx-muted);font-weight:700;flex:none;border:3px solid #fff;box-shadow:var(--gx-shadow)}
.gx-welcome{text-align:center;padding:1rem 0}
.gx-welcome .seal{width:92px;height:92px;margin:0 auto 1rem;border-radius:50%;background:linear-gradient(135deg,var(--gx-gold),var(--gx-gold-2));display:grid;place-items:center;color:var(--gx-navy);font-size:2.4rem;box-shadow:0 12px 30px rgba(212,175,55,.35)}
@media(max-width:900px){.gx-auth{grid-template-columns:1fr}.gx-auth-aside{padding:1.4rem}.gx-auth-art,.gx-pillars,.gx-auth-aside p.lead{display:none}.gx-auth-aside h1{margin:1rem 0 0;font-size:1.3rem}}

/* ========== Espace /app ========== */
.gx-app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
.gx-side{background:var(--gx-navy);color:#cfd8e6;padding:1.2rem .9rem;position:sticky;top:0;height:100vh;overflow-y:auto;display:flex;flex-direction:column}
.gx-side .gx-logo{display:block;padding:.3rem .5rem 1.2rem}.gx-side .gx-logo img{height:40px;background:#fff;border-radius:8px;padding:5px 9px}
.gx-side-me{display:flex;gap:.7rem;align-items:center;padding:.8rem;border-radius:12px;background:rgba(255,255,255,.06);margin-bottom:1rem}
.gx-side-me .av{width:42px;height:42px;border-radius:50%;background:#3a5079 center/cover;display:grid;place-items:center;color:#fff;font-weight:700;flex:none}
.gx-side-me strong{color:#fff;font-size:.9rem;display:block;line-height:1.2}
.gx-side-me small{color:#9fb0c8;font-size:.74rem}
.gx-nav{list-style:none;margin:0;padding:0}
.gx-nav a{display:flex;align-items:center;gap:.75rem;padding:.65rem .8rem;border-radius:10px;color:#cfd8e6;font-weight:600;font-size:.9rem;text-decoration:none!important}
.gx-nav a i{width:18px;text-align:center;color:#8ea2c0}
.gx-nav a:hover{background:rgba(255,255,255,.07);color:#fff}
.gx-nav a.active{background:var(--gx-gold);color:var(--gx-navy)}.gx-nav a.active i{color:var(--gx-navy)}
.gx-nav .count{margin-left:auto;background:#e55353;color:#fff;border-radius:99px;font-size:.7rem;padding:.05em .5em}
.gx-side-foot{margin-top:auto;padding-top:1rem;border-top:1px solid rgba(255,255,255,.08)}
.gx-main{min-width:0}
.gx-top{display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:1rem 1.8rem;background:#fff;border-bottom:1px solid var(--gx-line);position:sticky;top:0;z-index:5}
.gx-top h1{font-size:1.25rem;margin:0}
.gx-burger{display:none;background:none;border:0;font-size:1.3rem;color:var(--gx-navy);cursor:pointer}
.gx-content{padding:1.6rem 1.8rem 3rem;max-width:1200px}
.gx-grid{display:grid;gap:1.2rem}
.gx-grid-4{grid-template-columns:repeat(4,1fr)}.gx-grid-3{grid-template-columns:repeat(3,1fr)}.gx-grid-2{grid-template-columns:2fr 1fr}
@media(max-width:1100px){.gx-grid-4{grid-template-columns:repeat(2,1fr)}.gx-grid-3{grid-template-columns:repeat(2,1fr)}.gx-grid-2{grid-template-columns:1fr}}
@media(max-width:560px){.gx-grid-4,.gx-grid-3{grid-template-columns:1fr}}
.gx-stat{display:flex;gap:1rem;align-items:center}
.gx-stat .ic{width:48px;height:48px;border-radius:12px;display:grid;place-items:center;font-size:1.2rem;background:#eef2f8;color:var(--gx-navy);flex:none}
.gx-stat .v{font-size:1.6rem;font-weight:800;color:var(--gx-navy);line-height:1}
.gx-stat .l{font-size:.8rem;color:var(--gx-muted);font-weight:600}
.gx-progress{height:10px;border-radius:99px;background:#e6ebf3;overflow:hidden}
.gx-progress>span{display:block;height:100%;background:linear-gradient(90deg,var(--gx-gold),var(--gx-gold-2));border-radius:99px}
.gx-list{list-style:none;margin:0;padding:0}
.gx-list li{display:flex;gap:.8rem;align-items:center;padding:.7rem 0;border-bottom:1px solid var(--gx-line);font-size:.9rem}
.gx-list li:last-child{border-bottom:0}
.gx-list .ic{width:34px;height:34px;border-radius:9px;background:#eef2f8;color:var(--gx-navy);display:grid;place-items:center;flex:none;font-size:.85rem}
.gx-list time{margin-left:auto;color:var(--gx-muted);font-size:.78rem;white-space:nowrap}
.gx-table{width:100%;border-collapse:collapse;font-size:.9rem}
.gx-table th{text-align:left;font-size:.75rem;text-transform:uppercase;letter-spacing:.05em;color:var(--gx-muted);padding:.6rem .7rem;border-bottom:1px solid var(--gx-line)}
.gx-table td{padding:.75rem .7rem;border-bottom:1px solid var(--gx-line);vertical-align:middle}
.gx-table .thumb{width:56px;height:40px;border-radius:8px;object-fit:cover;background:#eef2f8}
.gx-table-wrap{overflow-x:auto}
.gx-tabs{display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:1rem}
.gx-tabs a{padding:.45rem .9rem;border-radius:99px;background:#fff;border:1px solid var(--gx-line);font-weight:600;font-size:.84rem;color:var(--gx-navy);text-decoration:none!important}
.gx-tabs a.active{background:var(--gx-navy);color:#fff;border-color:var(--gx-navy)}
.gx-media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:.9rem}
.gx-media{position:relative;border-radius:12px;overflow:hidden;background:#dde4ef;aspect-ratio:1;border:1px solid var(--gx-line)}
.gx-media img{width:100%;height:100%;object-fit:cover;display:block}
.gx-media .meta{position:absolute;inset:auto 0 0 0;padding:.5rem .6rem;background:linear-gradient(transparent,rgba(10,20,35,.85));color:#fff;font-size:.76rem;display:flex;justify-content:space-between;align-items:center;gap:.4rem}
.gx-media .flags{position:absolute;top:.45rem;left:.45rem;display:flex;gap:.3rem}
.gx-media details{position:absolute;top:.4rem;right:.4rem}
.gx-media summary{list-style:none;cursor:pointer;width:30px;height:30px;border-radius:8px;background:rgba(255,255,255,.92);display:grid;place-items:center;color:var(--gx-navy)}
.gx-media summary::-webkit-details-marker{display:none}
.gx-media details[open]>div{position:absolute;right:0;top:36px;width:250px;background:#fff;border-radius:12px;box-shadow:var(--gx-shadow);padding:.9rem;z-index:3;border:1px solid var(--gx-line)}
.gx-dropzone{border:2px dashed #c3cfe1;border-radius:14px;padding:1.4rem;text-align:center;background:#fafcff;cursor:pointer;transition:.15s}
.gx-dropzone.drag{border-color:var(--gx-blue);background:#eef5ff}
.gx-share{display:flex;gap:.5rem;flex-wrap:wrap}
.gx-share a,.gx-share button{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;border:1px solid var(--gx-line);background:#fff;color:var(--gx-navy);cursor:pointer;text-decoration:none!important}
.gx-share a:hover,.gx-share button:hover{border-color:var(--gx-navy)}
.gx-copy{display:flex;gap:.5rem}.gx-copy input{flex:1}
.gx-chart{display:flex;align-items:flex-end;gap:3px;height:120px;padding-top:.5rem}
.gx-chart span{flex:1;background:linear-gradient(180deg,var(--gx-blue),#5d9cf0);border-radius:4px 4px 0 0;min-height:2px;position:relative}
.gx-chart span:hover:after{content:attr(data-tip);position:absolute;bottom:105%;left:50%;transform:translateX(-50%);background:var(--gx-navy);color:#fff;font-size:.7rem;padding:.2em .5em;border-radius:6px;white-space:nowrap}
.gx-pagination{display:flex;gap:.35rem;justify-content:center;margin-top:1.4rem;flex-wrap:wrap}
.gx-pagination a,.gx-pagination span{min-width:38px;height:38px;padding:0 .7rem;border-radius:10px;display:grid;place-items:center;background:#fff;border:1px solid var(--gx-line);font-weight:600;font-size:.86rem;color:var(--gx-navy);text-decoration:none!important}
.gx-pagination .active{background:var(--gx-navy);color:#fff;border-color:var(--gx-navy)}
.gx-pagination .disabled{opacity:.45}
@media(max-width:900px){
  .gx-app{grid-template-columns:1fr}
  .gx-side{position:fixed;left:0;top:0;width:270px;z-index:30;transform:translateX(-100%);transition:transform .2s}
  .gx-side.open{transform:none;box-shadow:0 0 0 100vmax rgba(10,20,35,.45)}
  .gx-burger{display:block}.gx-content{padding:1.1rem}.gx-top{padding:.8rem 1.1rem}
}

/* Éditeur d'article */
.gx-editor{border:1.5px solid var(--gx-line);border-radius:12px;background:#fff;overflow:hidden}
.gx-editor:focus-within{border-color:var(--gx-blue)}
.gx-toolbar{display:flex;flex-wrap:wrap;gap:.15rem;padding:.4rem;border-bottom:1px solid var(--gx-line);background:#f8fafd;position:sticky;top:64px;z-index:2}
.gx-toolbar button{min-width:34px;height:34px;border:0;border-radius:8px;background:transparent;color:var(--gx-navy);cursor:pointer;font:700 .85rem 'Montserrat',sans-serif}
.gx-toolbar button:hover,.gx-toolbar button.on{background:#e6edf7}
.gx-toolbar .sep{width:1px;background:var(--gx-line);margin:.3rem .2rem}
.gx-editable{min-height:360px;padding:1.1rem 1.2rem;outline:none;font-size:1rem;line-height:1.7}
.gx-editable:empty:before{content:attr(data-placeholder);color:#9aa8bd}
.gx-editable img{max-width:100%;border-radius:10px}
.gx-editable blockquote,.gx-prose blockquote{border-left:4px solid var(--gx-gold);margin:1rem 0;padding:.3rem 1rem;color:#38475e;background:#fbf8ee;border-radius:0 8px 8px 0}

/* ========== Pages publiques ========== */
.gx-pub-head{background:#fff;border-bottom:1px solid var(--gx-line);position:sticky;top:0;z-index:20}
.gx-pub-head .in{max-width:1200px;margin:auto;display:flex;align-items:center;gap:1.2rem;padding:.7rem 1.2rem}
.gx-pub-head img{height:42px}
.gx-pub-head nav{display:flex;gap:1.1rem;margin-left:auto;align-items:center;flex-wrap:wrap}
.gx-pub-head nav a{color:var(--gx-navy);font-weight:600;font-size:.9rem}
.gx-wrap{max-width:1200px;margin:auto;padding:0 1.2rem}
.gx-hero-cover{height:300px;background:linear-gradient(135deg,#1a2942,#2c4a78 60%,#d4af37) center/cover no-repeat;position:relative}
.gx-profile-head{display:flex;gap:1.5rem;align-items:flex-end;margin-top:-70px;position:relative;flex-wrap:wrap}
.gx-profile-av{width:150px;height:150px;border-radius:50%;border:5px solid #fff;background:#e2e8f1 center/cover;box-shadow:var(--gx-shadow);display:grid;place-items:center;font-size:2.6rem;font-weight:800;color:var(--gx-navy);flex:none}
.gx-profile-id{flex:1;min-width:240px;padding-bottom:.6rem}
.gx-profile-id h1{font-size:2rem;margin:0}
.gx-profile-id .head{color:var(--gx-muted);font-weight:600}
.gx-meta{display:flex;gap:1rem;flex-wrap:wrap;color:var(--gx-muted);font-size:.88rem;margin-top:.4rem}
.gx-socials{display:flex;gap:.5rem;flex-wrap:wrap}
.gx-socials a{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:#fff;border:1px solid var(--gx-line);color:var(--gx-navy)}
.gx-section{padding:2.2rem 0}
.gx-section h2{font-size:1.35rem;display:flex;align-items:center;gap:.6rem}
.gx-section h2:before{content:"";width:6px;height:22px;border-radius:3px;background:var(--gx-gold)}
.gx-post-card{display:flex;flex-direction:column;background:#fff;border:1px solid var(--gx-line);border-radius:var(--gx-radius);overflow:hidden;box-shadow:var(--gx-shadow);height:100%;color:inherit!important;text-decoration:none!important;transition:transform .15s}
.gx-post-card:hover{transform:translateY(-3px)}
.gx-post-card .img{aspect-ratio:16/9;background:#dfe6f0 center/cover}
.gx-post-card .body{padding:1rem 1.1rem 1.2rem;display:flex;flex-direction:column;gap:.45rem;flex:1}
.gx-post-card h3{font-size:1.05rem;margin:0;color:var(--gx-navy)}
.gx-post-card p{margin:0;color:var(--gx-muted);font-size:.88rem}
.gx-post-card .foot{margin-top:auto;display:flex;justify-content:space-between;font-size:.78rem;color:var(--gx-muted)}
.gx-person{display:flex;flex-direction:column;align-items:center;text-align:center;background:#fff;border:1px solid var(--gx-line);border-radius:var(--gx-radius);box-shadow:var(--gx-shadow);padding:1.4rem 1rem;color:inherit!important;text-decoration:none!important;transition:transform .15s}
.gx-person:hover{transform:translateY(-3px)}
.gx-person .av{width:88px;height:88px;border-radius:50%;background:#e2e8f1 center/cover;display:grid;place-items:center;font-weight:800;font-size:1.5rem;color:var(--gx-navy);margin-bottom:.7rem}
.gx-person h3{font-size:1rem;margin:0}
.gx-person p{font-size:.84rem;color:var(--gx-muted);margin:.25rem 0 0}
.gx-filters{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:.7rem;margin:1.4rem 0}
@media(max-width:900px){.gx-filters{grid-template-columns:1fr 1fr}}
.gx-prose{font-size:1.06rem;line-height:1.8;color:#1f2d44}
.gx-prose h2{font-size:1.45rem;margin-top:1.6em}.gx-prose h3{font-size:1.2rem;margin-top:1.4em}
.gx-prose img{border-radius:12px;margin:1rem 0}
.gx-prose a{text-decoration:underline}
.gx-video{position:relative;aspect-ratio:16/9;border-radius:12px;overflow:hidden;background:#0d1b2e}
.gx-video iframe,.gx-video video{position:absolute;inset:0;width:100%;height:100%;border:0}
.gx-pub-foot{background:var(--gx-navy);color:#b9c5d8;padding:2rem 0;margin-top:3rem;font-size:.85rem}
.gx-pub-foot a{color:#fff}
.gx-lightbox{position:fixed;inset:0;background:rgba(8,14,26,.92);display:none;align-items:center;justify-content:center;z-index:100;padding:2rem}
.gx-lightbox.open{display:flex}
.gx-lightbox img{max-height:86vh;border-radius:10px}
.gx-lightbox button{position:absolute;top:1rem;right:1rem;background:#fff;border:0;border-radius:50%;width:42px;height:42px;font-size:1.2rem;cursor:pointer}
</style>
