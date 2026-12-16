<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'TaraBasa AI')</title>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ substr(md5_file(public_path('css/fonts.css')), 0, 10) }}">
<style>
  :root{
    --sky-50:#eef6ff; --sky-100:#dcedff;
    --blue-500:#1c7ed6; --blue-600:#0f5fae; --blue-700:#0a3d73;
    --navy-900:#131f2b; --slate-600:#5b6b7a; --slate-400:#8a97a3;
    --danger:#d64545; --danger-bg:#fdecec; --danger-border:#f3c9c9;
    --success:#1f9e83; --success-bg:#e9f7f3;
    --amber:#c9820b; --amber-bg:#fef6e6;
    --line:#e3ebf2; --surface:#ffffff; --bg-0:#f6faff;
    --shadow-sm:0 1px 2px rgba(19,31,43,0.06);
    --radius-lg:22px; --radius-md:16px; --radius-sm:10px;
  }
  *{box-sizing:border-box;}
  html,body{margin:0;padding:0;}
  body{
    min-height:100vh; font-family:'Inter',sans-serif; color:var(--navy-900);
    background:
      radial-gradient(1100px 620px at 82% -8%, var(--sky-100), transparent 60%),
      radial-gradient(900px 500px at -10% 110%, var(--sky-100), transparent 55%),
      var(--bg-0);
    background-attachment:fixed;
    display:flex; align-items:safe center; justify-content:center;
    padding:32px 20px 48px;
  }
  .card-outer{ width:100%; max-width:440px; animation:cardRise .5s ease both; }
  @keyframes cardRise{ from{ opacity:0; transform:translateY(14px); } to{ opacity:1; transform:translateY(0); } }
  .back-link{
    display:inline-flex; align-items:center; gap:6px; background:none; border:none;
    color:var(--slate-600); font:600 13px/1 'Inter',sans-serif; cursor:pointer;
    margin-bottom:14px; padding:2px; border-radius:6px; text-decoration:none;
    transition:color .15s ease; position:relative;
  }
  /* the tap area is 44px tall; what is drawn does not change */
  .back-link::after{ content:''; position:absolute; inset:-14px -10px; }
  .back-link:hover{ color:var(--blue-600); }
  .back-link svg{ transition:transform .15s ease; }
  .back-link:hover svg{ transform:translateX(-2px); }
  /* Real clay depth, matching the landing page's own card recipe: a soft
     ambient shadow plus a tighter contact shadow, an inset highlight along
     the top edge and a faint inset shade along the bottom, and a subtle
     corner glow instead of a flat white fill. */
  .card{
    position:relative; overflow:hidden;
    background:
      radial-gradient(120% 90% at 12% -10%, rgba(28,126,214,.05) 0%, rgba(28,126,214,0) 55%),
      var(--surface);
    border-radius:30px; padding:34px 32px;
    box-shadow:
      0 30px 54px -28px rgba(19,31,43,.32),
      0 10px 18px -12px rgba(19,31,43,.16),
      inset 0 2px 0 #fff,
      inset 0 -1px 0 var(--line);
  }
  .logo-badge{
    width:50px;height:50px;border-radius:15px; overflow:hidden; margin-bottom:16px; position:relative;
    box-shadow:0 8px 16px -6px rgba(15,95,174,.5), inset 0 2px 0 rgba(255,255,255,.35);
  }
  .logo-badge img{ width:100%; height:100%; object-fit:cover; display:block; }
  h1{ font-family:'Baloo 2',sans-serif; font-size:26px; font-weight:700; margin:0 0 5px; }
  .sub{ margin:0 0 24px; font-size:15px; color:var(--slate-600); font-weight:500; line-height:1.55; }
  .role-badge{
    display:inline-flex; align-items:center; gap:8px; background:var(--sky-50); border:1px solid var(--line);
    border-radius:999px; padding:6px 14px 6px 6px; font-size:12.5px; font-weight:600; color:var(--slate-600);
    margin-bottom:18px;
  }
  .role-badge .icon{
    width:22px;height:22px;border-radius:50%; display:flex;align-items:center;justify-content:center; color:#fff;
    box-shadow:inset 0 2px 0 rgba(255,255,255,.5), inset 0 -2px 3px rgba(0,0,0,.22);
  }
  .role-badge .icon.teacher{ background:linear-gradient(150deg,var(--blue-500),var(--blue-700)); }
  .role-badge .icon.parent{ background:linear-gradient(150deg,#28b895,#1f9e83); }
  .role-badge .icon.admin{ background:linear-gradient(150deg,#4a5b6b,var(--navy-900)); }
  .field{ display:flex; flex-direction:column; gap:6px; margin-bottom:15px; }
  .field label{ font-size:13px; font-weight:700; }
  .field .opt{ font-size:11px; font-weight:600; color:var(--slate-400); margin-left:3px; }
  .name-row{ display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .name-row.three{ grid-template-columns:1fr 74px 1fr; }
  .name-row.four{ grid-template-columns:1fr 112px; align-items:end; }
  .name-row.four select{
    width:100%; height:45px; font:500 15px 'Inter',sans-serif; padding:0 10px; border:1.5px solid var(--line);
    border-radius:12px; background:var(--bg-0); color:var(--navy-900); outline:none;
    box-shadow:inset 0 2px 4px rgba(19,31,43,.05);
  }
  .name-row.four select:focus{ border-color:var(--blue-500); box-shadow:0 0 0 4px rgba(28,126,214,0.14); }
  .field-icon-btn{
    position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none;
    cursor:pointer; color:var(--slate-400); padding:4px; border-radius:6px; display:flex;
    transition:color .15s ease;
  }
  .field-icon-btn:hover{ color:var(--blue-600); }
  /* A faint inset "carved-in" shadow instead of a flat bordered box, the
     same tactile-field language as the landing page's parent-gate input. */
  input{
    width:100%; font:500 15px/1 'Inter',sans-serif; padding:12.5px 13px; border:1.5px solid var(--line);
    border-radius:12px; background:var(--bg-0); color:var(--navy-900); outline:none;
    box-shadow:inset 0 2px 4px rgba(19,31,43,.05);
    transition:border-color .15s ease, box-shadow .15s ease, background .15s ease;
  }
  input::placeholder{ color:var(--slate-400); font-weight:500; }
  input:focus{ border-color:var(--blue-500); background:var(--surface); box-shadow:inset 0 2px 4px rgba(19,31,43,.05), 0 0 0 4px rgba(28,126,214,0.14); }
  input.error{ border-color:var(--danger); }
  .field-error{ font-size:12px; color:var(--danger); font-weight:600; margin-top:2px; }
  .divider-label{
    font-size:11px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:var(--slate-400);
    margin:6px 0 14px; display:flex; align-items:center; gap:8px;
  }
  .divider-label::after{ content:""; flex:1; height:1px; background:var(--line); }
  .verify-note{
    display:flex; gap:10px; background:var(--sky-50); border:1px solid var(--line); border-radius:13px;
    padding:12px 13px; font-size:12px; color:var(--slate-600); font-weight:500; line-height:1.5; margin-bottom:18px;
  }
  .verify-note svg{ flex-shrink:0; margin-top:1px; color:var(--blue-600); }
  .verify-note.success{ background:var(--success-bg); }
  .verify-note.success svg{ color:var(--success); }
  .verify-note.amber{ background:var(--amber-bg); }
  .verify-note.amber svg{ color:var(--amber); }
  .form-error-banner{
    display:flex; gap:8px; align-items:flex-start; background:var(--danger-bg); border:1px solid var(--danger-border);
    color:var(--danger); border-radius:11px; padding:11px 13px; font-size:12.5px; font-weight:600;
    margin-bottom:16px;
  }
  /* A real pressable clay button - a solid base-color edge under it plus a
     soft ambient shadow, an inset highlight along the top, lifts on hover
     and genuinely sinks on press, matching the landing page's own button
     recipe instead of a flat gradient pill. */
  .submit-btn{
    width:100%; padding:14.5px; min-height:44px; border:none; border-radius:14px; font:700 16px/1 'Inter',sans-serif;
    cursor:pointer; background:linear-gradient(160deg, var(--blue-500), var(--blue-700)); color:#fff;
    box-shadow:
      0 4px 0 var(--blue-700),
      0 16px 26px -12px rgba(15,95,174,.6),
      inset 0 2px 0 rgba(255,255,255,.3);
    transition:transform .15s ease, box-shadow .15s ease, opacity .15s ease;
  }
  .submit-btn:hover{ transform:translateY(-2px); }
  .submit-btn:active{
    transform:translateY(2px);
    box-shadow:0 1px 0 var(--blue-700), 0 6px 12px -8px rgba(15,95,174,.6), inset 0 2px 0 rgba(255,255,255,.3);
  }
  .submit-btn:disabled{ opacity:.65; cursor:not-allowed; transform:none; box-shadow:0 4px 0 var(--blue-700), 0 16px 26px -12px rgba(15,95,174,.6), inset 0 2px 0 rgba(255,255,255,.3); }
  .switch-note{ text-align:center; font-size:13.5px; color:var(--slate-600); font-weight:500; margin:20px 0 0; }
  .switch-note a{ color:var(--blue-600); font-weight:700; text-decoration:none; transition:color .15s ease; position:relative; }
  .switch-note a::after{ content:''; position:absolute; inset:-16px -8px; }
  .switch-note a:hover{ text-decoration:underline; }

  a:focus-visible, button:focus-visible{
    outline:2px solid var(--blue-500); outline-offset:2px;
  }

  @media (prefers-reduced-motion: reduce){
    .card-outer{ animation:none; }
  }
</style>
</head>
<body>
<div class="card-outer">
  <a href="{{ route('landing') }}" class="back-link">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M15 6l-6 6 6 6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    Back to role select
  </a>
  <div class="card">
    <div class="logo-badge"><img src="{{ asset('images/logo.png') }}" alt="TaraBasa AI logo"></div>
    @yield('content')
  </div>
  @include('partials.legal-links')
</div>
</body>
</html>
