{{--
  Every game fits one screen: the way back sits in the top corner, and Tara, the words and the microphone take their size from the
  height of the window, so nothing to tap is pushed below it. Included after each game's own styles.
--}}
<style>
  body{ padding:10px 14px 12px; }
  @media (min-width:700px){ .wrap{ max-width:min(960px, 96vw); } }
  .top-bar{ min-height:44px; margin-bottom:4px; padding:0 52px; gap:12px; }
  .level-badge{ padding:7px 14px 6px; font-size:18px; box-shadow:0 3px 0 var(--lv-lip, #a7dcc0); }
  .level-badge .badge-svg{ width:20px; height:20px; }
  .attempt-label{ font-size:17px; }
  .progress-wrap{ display:flex; align-items:center; justify-content:center; gap:14px; margin-bottom:6px; }
  .progress-label{ margin:0; font-size:15px; }
  .card{ padding:clamp(8px,1.6vh,24px) 14px; }
  .back-link{ position:fixed; left:10px; top:10px; z-index:5; width:44px; height:44px; margin:0; padding:0; border-radius:50%; display:grid; place-items:center; font-size:0; }
  .back-link::after{ content:''; width:10px; height:10px; margin-left:5px; border-left:4px solid; border-bottom:4px solid; transform:rotate(45deg); }

  .owl-lottie{ width:clamp(90px,15vh,170px); margin:0 auto; }
  h1{ font-size:clamp(22px,3.6vh,34px); margin:0 0 4px; }
  .ask{ margin:0 0 2px; }
  .mic-zone{ margin:2px 0 0; }
  .mic-btn{ width:clamp(62px,10.5vh,96px); height:clamp(62px,10.5vh,96px); margin:2px auto 4px; }
  .mic-btn .badge-svg{ width:48%; height:48%; }
  .say-note{ margin:2px 0 0; font-size:clamp(16px,2.5vh,22px); }
  .skip-btn{ margin-top:2px; }
  .big-btn{ padding:clamp(9px,1.6vh,17px) 24px; }

  /* Balloon Pop */
  .ask b{ font-size:clamp(32px,6vh,56px); }
  .bl-row{ margin:6px 0 0; padding-bottom:24px; }
  .bl{ width:auto; height:clamp(84px,26vh,250px); aspect-ratio:5/6; font-size:clamp(18px,4.4vh,44px); }
  .bl::after{ bottom:-22px; height:22px; }
  /* Word Train */
  .train{ margin:6px 0 0; gap:20px 14px; padding-bottom:14px; }
  .car{ padding:clamp(10px,2.2vh,18px) 16px; font-size:clamp(22px,5.6vh,50px); }
  .car.letter{ padding:clamp(9px,1.6vh,14px) 16px; font-size:clamp(28px,5.4vh,50px); }
  /* Sentence Stars */
  .stars{ margin:0 0 4px; }
  .star-slot{ width:clamp(30px,5.4vh,52px); height:clamp(30px,5.4vh,52px); }
  .sentence{ padding:clamp(8px,2.2vh,26px) 14px; line-height:1.5; font-size:clamp(22px,5.4vh,48px); }
  .sentence.long{ font-size:clamp(20px,3.6vh,32px); }
  /* Syllable Steps */
  .stepbar{ margin-bottom:6px; }
  .stepbar i{ width:28px; height:28px; margin-bottom:2px; }
  #stage{ min-height:0; }
  .instr{ margin-bottom:4px; }
  .spk{ width:clamp(44px,7vh,56px); height:clamp(44px,7vh,56px); }
  .part{ min-height:clamp(62px,11vh,96px); padding:8px; }
  .part b, .seg2, .jt{ font-size:clamp(30px,5.6vh,46px); }
  .part .reps{ margin-top:6px; }
  .jt{ min-height:clamp(60px,11vh,88px); }
  .clap-btn{ width:clamp(60px,11vh,96px); height:clamp(60px,11vh,96px); margin:6px auto 4px; }
  #stage .listen-btn{ margin-bottom:6px; padding:7px 16px 6px; }
  .only-mic{ margin-top:0; }

  /* a wide screen: Tara stands beside what she asks */
  @media (min-width:700px){
    #playArea{ display:flex; flex-wrap:wrap; justify-content:center; align-items:center; column-gap:18px; }
    #playArea > *{ flex:0 0 100%; }
    #playArea > .owl-lottie, #playArea > .ask{ flex:0 0 auto; margin-left:0; margin-right:0; }
    #playArea:has(> .ask) > .owl-lottie{ width:clamp(90px,16vh,180px); }
  }
  @media (max-width:520px){
    .owl-lottie{ width:clamp(78px,11vh,124px); }
    .bl{ width:auto; height:clamp(72px,13vh,130px); font-size:clamp(17px,2.8vh,26px); }
    .sentence{ font-size:clamp(21px,3.6vh,32px); }
    .sentence.long{ font-size:clamp(19px,3vh,26px); }
  }
  /* The how-to speaker stays reachable on short screens: it sits in the corner and takes no height. */
  @media (max-height:999px){ #footNote{ position:fixed; right:12px; bottom:calc(12px + env(safe-area-inset-bottom, 0px)); margin:0; z-index:20; } }
  /* Tara stays unless the window really is too short for her */
  .owl-lottie{ display:block; }
  @media (max-height:680px){ .stepbar small{ display:none; } }
  @media (max-height:559px){ .owl-lottie{ display:none; } }
  @media (max-width:520px) and (max-height:679px){ .owl-lottie{ display:none; } }
</style>
