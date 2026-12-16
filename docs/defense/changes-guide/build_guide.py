"""
Builds TaraBasa-Changes-Study-Guide.html (one self-contained page: pictures and diagrams are inside it).

Run from anywhere:  python -I docs/defense/changes-guide/build_guide.py
Pictures come from ./img (the owner's live screenshots cropped to the dialogs, and screenshots of the local app on demo data).
Written 2026-12-16. Every number in it was read from the code or config on that day; each section says which.
"""
import base64
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import erd_svg as E  # noqa: E402


def img(name):
    path = os.path.join(HERE, 'img', name)
    ext = name.rsplit('.', 1)[1].lower()
    mime = 'image/png' if ext == 'png' else 'image/jpeg'
    with open(path, 'rb') as f:
        return f'data:{mime};base64,' + base64.b64encode(f.read()).decode('ascii')


def fig(name, caption, tag='', cls=''):
    return (f'<figure class="shot {cls}"><img src="{img(name)}" alt="{caption}"><figcaption>{tag} {caption}</figcaption></figure>')


NEW = '<span class="tag new">NEW</span>'
LIVE = '<span class="tag live">LIVE</span>'
LOCAL = '<span class="tag local">LOCAL ONLY</span>'
IDEA = '<span class="tag idea">IDEA, NOT BUILT</span>'
SAME = '<span class="tag same">UNCHANGED</span>'
OPEN = '<span class="tag open">OWNER DECIDES</span>'


def flow(steps):
    items = ''.join(f'<li>{s}</li>' for s in steps)
    return f'<ol class="flow">{items}</ol>'


def g1(text):
    return f'<div class="g1"><div class="g1h">Like you are in Grade 1</div>{text}</div>'


def beside(left, svg, cap):
    return f'<div class="beside"><div>{left}</div><figure class="erdfig"><div class="scroll">{svg}</div><figcaption>{cap}</figcaption></figure></div>'


CSS = """
:root{
  --bg:#f6f3ee; --card:#ffffff; --ink:#1c2733; --mute:#5b6773; --line:#ddd6c9; --soft:#efe9de;
  --navy:#14304f; --blue:#1f6fb8; --orange:#d9731a; --green:#1f8a5b; --purple:#6a4bb8; --red:#b5361f; --amber:#a86b00;
  --newbg:#fff0dd; --livebg:#e2f4ea; --localbg:#e4eefb; --ideabg:#eee8fb; --openbg:#fde7e2;
}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 "Segoe UI",system-ui,-apple-system,Roboto,Arial,sans-serif}
.page{display:grid;grid-template-columns:240px minmax(0,1fr);gap:28px;max-width:1360px;margin:0 auto;padding:24px 20px 80px}
nav.toc{position:sticky;top:16px;align-self:start;max-height:calc(100vh - 32px);overflow:auto;font-size:14px;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px}
nav.toc b{display:block;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--mute);margin:0 0 8px}
nav.toc a{display:block;color:var(--navy);text-decoration:none;padding:5px 6px;border-radius:6px;line-height:1.35}
nav.toc a:hover{background:var(--soft)}
nav.toc a.sub{padding-left:16px;color:var(--mute);font-size:13px}
main{min-width:0}
header.top{background:var(--navy);color:#fff;border-radius:16px;padding:28px 30px;margin-bottom:22px}
header.top h1{margin:0 0 6px;font-size:30px;line-height:1.2;text-wrap:balance}
header.top p{margin:6px 0 0;color:#d6e2f0;max-width:70ch}
h2{font-size:26px;line-height:1.25;margin:0 0 6px;color:var(--navy);text-wrap:balance}
h3{font-size:19px;margin:24px 0 8px;color:var(--navy)}
h4{font-size:16px;margin:16px 0 6px}
section{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:26px 28px;margin:0 0 22px;scroll-margin-top:14px}
section>.lead{color:var(--mute);margin:2px 0 14px;max-width:75ch}
p,li{max-width:78ch}
.tag{display:inline-block;font-size:11px;font-weight:700;letter-spacing:.07em;padding:2px 8px;border-radius:999px;vertical-align:middle;white-space:nowrap}
.tag.new{background:var(--orange);color:#fff}
.tag.live{background:var(--livebg);color:var(--green);border:1px solid #b9dfca}
.tag.local{background:var(--localbg);color:var(--blue);border:1px solid #bcd3ef}
.tag.idea{background:var(--ideabg);color:var(--purple);border:1px solid #d3c8f1}
.tag.same{background:#eee;color:#555;border:1px solid #d8d8d8}
.tag.open{background:var(--openbg);color:var(--red);border:1px solid #f1c3ba}
.g1{background:#fff8e7;border:1px solid #f0dca8;border-left:6px solid #e8b53a;border-radius:10px;padding:12px 16px;margin:14px 0}
.g1h{font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--amber);margin-bottom:4px}
.g1 p{margin:6px 0}
.note{background:#f3f6fa;border:1px solid #d9e3ef;border-radius:10px;padding:10px 14px;margin:12px 0;font-size:15px}
.warn{background:#fff3ef;border:1px solid #f1c3ba;border-left:6px solid var(--red);border-radius:10px;padding:10px 14px;margin:12px 0}
.ok{background:#eef8f2;border:1px solid #bfe0cc;border-left:6px solid var(--green);border-radius:10px;padding:10px 14px;margin:12px 0}
ol.flow{list-style:none;counter-reset:s;margin:10px 0;padding:0}
ol.flow>li{counter-increment:s;position:relative;padding:8px 10px 8px 46px;margin:6px 0;background:#f7f9fc;border:1px solid #dde6f1;border-radius:10px}
ol.flow>li::before{content:counter(s);position:absolute;left:10px;top:8px;width:26px;height:26px;border-radius:50%;background:var(--blue);color:#fff;font-weight:700;display:grid;place-items:center;font-size:14px}
table{border-collapse:collapse;width:100%;margin:10px 0;font-size:15px}
.tw{overflow-x:auto;margin:10px 0}
th,td{border:1px solid var(--line);padding:7px 10px;text-align:left;vertical-align:top}
th{background:var(--soft);font-size:13px;letter-spacing:.03em}
td.num,th.num{text-align:right;font-variant-numeric:tabular-nums}
.c-non{background:#efe6fb}.c-emg{background:#fdecc8}.c-ins{background:#d8e8fa}.c-ind{background:#d6f0e2}
.beside{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:22px;align-items:start;margin:14px 0}
.erdfig{margin:0;background:#fbfaf7;border:1px solid var(--line);border-radius:12px;padding:10px;position:sticky;top:12px}
.erdfig figcaption{font-size:13px;color:var(--mute);margin-top:6px}
.scroll{overflow-x:auto}
figure.shot{margin:14px 0;background:#fbfaf7;border:1px solid var(--line);border-radius:12px;padding:10px}
figure.shot img{display:block;max-width:100%;height:auto;border-radius:8px;border:1px solid var(--line);margin:0 auto}
figure.shot figcaption{font-size:13px;color:var(--mute);margin-top:8px}
figure.shot.phone img{max-width:min(280px,100%)}
.phones{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start}.phones figure{flex:1 1 220px;margin:0;min-width:0}
.two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.card{border:1px solid var(--line);border-radius:12px;padding:12px 14px;background:#fff}
.card h4{margin:0 0 4px}
svg.erd{width:100%;height:auto;min-width:560px;display:block}
svg.erd .body{fill:#fff;stroke:#1c2733;stroke-width:1.2}
svg.erd .hd{fill:#14304f}
svg.erd .tt{fill:#fff;font:700 14px "Segoe UI",Arial,sans-serif}
svg.erd .tg{fill:#8a96a3;font:700 10px "Segoe UI",Arial,sans-serif}
svg.erd .tg.pk{fill:#b5361f}.tg.fk{fill:#1f6fb8}.tg.uq{fill:#6a4bb8}
svg.erd .cl{fill:#1c2733;font:12.5px Consolas,"Courier New",monospace}
svg.erd .nt{fill:#5b6773;font:12px "Segoe UI",Arial,sans-serif}
svg.erd .lb{fill:#14304f;font:600 12px "Segoe UI",Arial,sans-serif;paint-order:stroke;stroke:#fbfaf7;stroke-width:4px}
svg.erd .rel polyline{fill:none;stroke:#2b3a4a;stroke-width:1.6}
svg.erd .rel line{stroke:#2b3a4a;stroke-width:1.6}
svg.erd .rel .o{fill:#fbfaf7;stroke:#2b3a4a;stroke-width:1.6}
svg.erd .rel.dashed polyline{stroke-dasharray:6 5;stroke:#6a4bb8}
.kbd{font:13px Consolas,monospace;background:#eef1f5;border:1px solid #d9dfe7;border-radius:5px;padding:1px 6px}
code{font:13.5px Consolas,monospace;background:#eef1f5;border-radius:4px;padding:1px 5px}
details{border:1px solid var(--line);border-radius:10px;padding:8px 12px;margin:8px 0;background:#fff}
details summary{cursor:pointer;font-weight:600;color:var(--navy)}
.qa dt{font-weight:700;color:var(--navy);margin-top:14px}
.qa dd{margin:4px 0 0 0;max-width:78ch}
.kpi{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:12px 0}
.kpi div{background:#f7f9fc;border:1px solid #dde6f1;border-radius:10px;padding:10px 12px}
.kpi b{display:block;font-size:22px;color:var(--navy)}
.kpi span{font-size:13px;color:var(--mute)}
.bar{display:flex;height:26px;border-radius:7px;overflow:hidden;border:1px solid var(--line);margin:8px 0;font-size:12px}
.bar span{display:grid;place-items:center;white-space:nowrap}
footer{color:var(--mute);font-size:13px;margin-top:24px}
@media (max-width:1000px){
  .page{grid-template-columns:minmax(0,1fr)}
  nav.toc{position:static;max-height:none}
  .beside,.two,.three{grid-template-columns:minmax(0,1fr)}
  .beside>*,.two>*,.three>*,section{min-width:0}
  .erdfig{position:static}
  .kpi{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media (max-width:560px){
  .page{padding:12px 10px 60px;gap:14px}
  section{padding:18px 14px}
  header.top{padding:20px 18px}
  header.top h1{font-size:23px}
  h2{font-size:21px}
  .kpi{grid-template-columns:minmax(0,1fr)}
  th,td{padding:6px 7px}
  code{overflow-wrap:anywhere}
}
@media print{
  body{background:#fff;font-size:13px}
  nav.toc{display:none}
  .page{display:block;padding:0}
  section{break-inside:auto;border:none;padding:10px 0}
  .erdfig{position:static}
  figure,.g1,.card,ol.flow>li{break-inside:avoid}
}
"""

SECTIONS = []


def sec(id_, title, body, lead=None, toc=None, sub=False):
    SECTIONS.append((id_, toc or title, sub))
    lead_html = f'<p class="lead">{lead}</p>' if lead else ''
    return f'<section id="{id_}"><h2>{title}</h2>{lead_html}{body}</section>'


# ------------------------------------------------------------------------------------------------------------------- content

parts = []

parts.append(sec('start', 'How to read this guide', f"""
<p>This guide explains the screens the panel asked about, one at a time, in plain words. Every section has the same shape:
the picture of the real screen, a short story for a Grade 1 child, the steps of the screen, the reason (the basis), the table
behind it drawn as a diagram, and the questions the panel may ask.</p>

<h3>The signs</h3>
<div class="tw"><table>
<tr><td style="width:190px">{NEW}</td><td>Changed or built since the first defense (1 December 2026). If you see this sign, say it out loud: "this is new since last time".</td></tr>
<tr><td>{LIVE}</td><td>On the live site now (<code>tarabasa-ai.onrender.com</code>). The pictures marked "live" are real screenshots of it.</td></tr>
<tr><td>{LOCAL}</td><td>Built and tested on the computer only. Not on the live site, and in no phone build. It is shown from this computer.</td></tr>
<tr><td>{IDEA}</td><td>Talked about, drawn, maybe a proposal. Nothing is built. Say "we are proposing", never "we have".</td></tr>
<tr><td>{OPEN}</td><td>A decision only the owner (or the panel, or a person such as a reading expert) can make.</td></tr>
</table></div>

<div class="ok"><b>The one rule to remember.</b> The app has only ever been tried with computer voices. No real child, microphone or
class has used it. Every number that decides a child's level is either from DepEd's Phil-IRI manual (and we say so) or is the
team's own choice (and we say so). Nothing was trained. There is no dataset of children's recordings.</div>

<h3>The whole story in five lines</h3>
<ol class="flow">
<li>A <b>teacher</b> picks a <b>plan</b> (Starter, Plus or Pro) sized by how many learners and classes they have.</li>
<li>The teacher opens a <b>class</b> and types the <b>first and last day of the school year</b>. The app works out the rest of the calendar from those two dates.</li>
<li>Each child does a short <b>first reading check</b> (letters, words, then stories). The check decides the child's <b>level</b>.</li>
<li>Every later <b>reading</b> is scored. Only repeated strong readings move a child, one step at a time.</li>
<li>The <b>child</b>, the <b>parent</b> and the <b>teacher</b> each see the result in words that fit them.</li>
</ol>
""", lead='Written 16 December 2026 for the re-demo of 17 or 18 December. Everything here was checked against the code that day.', toc='How to read this guide'))

parts.append(sec('changes', 'What changed since the first defense', f"""
<div class="tw"><table>
<tr><th style="width:30%">Change</th><th>What it is, in one line</th><th style="width:150px">State</th></tr>
<tr><td>Teacher license and plans</td><td>A teacher sends a PRC license for checking, then picks a plan. Limits are enforced on the server.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>Generate by grade</td><td>Activities are written for the class's own grade only.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>School year dates</td><td>No fixed 1 June rule. A teacher types the first and last day. The app works out opens, move up, and read-only.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>Archive, not delete</td><td>A class, a child or an account is archived and can come back. Only the Admin erases for good.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>First reading check rebuilt</td><td>Letters, words, then Grade 1, 2, 3 stories with 5 questions. Built from Phil-IRI 2018.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>"Why this step" for parents</td><td>A plain-words page that shows how the check was worked out.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>Parent language and text size</td><td>English, Filipino or Cebuano, and three text sizes, for the parent's own screens.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>My words</td><td>The child's missed words, practised one at a time. One dot a day, three dots learns the word.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>Pictures on reading screens</td><td>502 built-in symbols for stories, word cards and book covers.</td><td>{NEW} {LIVE}</td></tr>
<tr><td>Practice words and the topic list in the database</td><td>The starter words and sentences, and the five topics, moved out of the code so a teacher and the Admin can change them. The Admin records which expert chose each topic.</td><td>{NEW} {LOCAL}</td></tr>
<tr><td>"Frustration" becomes "Emerging"</td><td>The panel found the manual's word harsh beside a child's name. Only the word changed. No number changed.</td><td>{NEW} {LOCAL}</td></tr>
<tr><td>"Reading level over time" line fixed</td><td>It used to say "Started at Proficient, now Developing" next to a chip that said "Instructional". It now uses the same words and the same rule as the chip.</td><td>{NEW} {LOCAL}</td></tr>
<tr><td>Study kit and ERD</td><td>Frustration basis corrected in the kit. ERD redrawn from the migrations: 36 tables, 53 keys.</td><td>{NEW} {LOCAL}</td></tr>
</table></div>
<div class="note">Commit hashes from the project notes: license and plans <code>0c49771</code>; school year, check, archive, parent language <code>b118567</code> (live 8 Dec);
My words <code>6469fd6</code>; pictures <code>fadde1b</code> and 502 symbols <code>f904ef9</code> (live 15 Dec). The live branch and <code>mobile-app</code> were both at <code>6cce195</code> at the start of today.
The commits made on 16 December (code <code>fccca34</code> and <code>c43b52b</code>, each followed by its documents) are on this computer only. <b>Nothing is pushed.</b> A phone build, 0.7.2, was made with all the phone code. It has not been sent or tried on a real phone.</div>
""", lead='Green means the panel can click it on the live site today. Blue means it is on this computer only.'))

parts.append(sec('erd', 'Reading a table diagram in three minutes', f"""
<p>An ERD (entity relationship diagram) shows <b>tables</b> and how they connect. Each box is a table. Each line is a relationship.
The little marks at the end of a line are called a <b>crow's foot</b> because "many" looks like a bird's foot. Read the mark that is
<b>next to a box</b>: it says how many rows of <b>that box</b> go with <b>one row</b> of the box at the other end.</p>
<div class="scroll">{E.legend()}</div>
<p>In a box, <span style="color:#b5361f;font-weight:700">PK</span> is the primary key (the row's own number),
<span style="color:#1f6fb8;font-weight:700">FK</span> is a foreign key (a number that points to a row in another table), and
<span style="color:#6a4bb8;font-weight:700">UQ</span> is a unique rule (no two rows may repeat it).</p>
{g1('<p>A <b>table</b> is a class list. A <b>row</b> is one child on the list. A <b>key</b> is the number on the child\'s name tag so nobody gets mixed up. A line between two lists says "this child belongs to that class".</p>')}
<div class="three">
<div class="card"><h4>One to one (1:1)</h4><p>One sign in belongs to at most one teacher record. We get this by making the foreign key <b>unique</b>.</p><div class="scroll">{E.d_primer_11()}</div></div>
<div class="card"><h4>One to many (1:N)</h4><p>One teacher types many school years. Most links in the app are this kind.</p><div class="scroll">{E.d_primer_1n()}</div></div>
<div class="card"><h4>Many to many (M:N)</h4><p>A parent can have many children, and a child can have many parents or guardians. A table cannot hold that directly, so a <b>bridge table</b> sits between them.</p><div class="scroll">{E.d_primer_mn()}</div></div>
</div>
<h3>Why these three, and why the bridge</h3>
<ul>
<li><b>1:1</b> is used for <code>users</code> to <code>teachers</code>, <code>users</code> to <code>parents</code>, and for photos (<code>learner_photos</code>, <code>user_photos</code>). One account, one role record, one photo.</li>
<li><b>1:N</b> is used everywhere else: a teacher has many classes, a class has many learners, a learner has many readings.</li>
<li><b>M:N</b> is used once: <code>parent_learners</code> joins parents and learners. Its unique pair (<code>parent_id</code> + <code>learner_id</code>) stops the same parent being linked to the same child twice. It also carries facts about the link itself: the relationship and who created it.</li>
</ul>
<div class="note">The full diagram (36 tables, 53 keys) is in <code>docs/database-reference/erd</code>, redrawn from the migrations by <code>tools/erd</code>. The diagrams in this guide show only what each screen needs.</div>
""", toc='ERD in three minutes'))

# ------------------------------------------------------------------------------------------------------ Screen 1: plan
parts.append(sec('plan', f'Screen 1. The plan window: sliders and the three plans {NEW} {LIVE}', f"""
{fig('live-plan-window.png', 'Live site: "Change your plan". With 15 learners and 2 classes, Starter is greyed out as "Too small" and Plus is the current plan.', LIVE)}

{g1('<p>Think of buying a bag at the market. You do not say "I want a bag". You say "I have 15 things in 2 piles". The seller hands you the smallest bag that fits. The two sliders are how a teacher says "this is how big my job is". The cards then show the smallest plan that fits. A card that is too small turns grey, like a shoe that is too small for your foot.</p>')}

<h3>What the two sliders mean</h3>
<div class="tw"><table>
<tr><th>Slider</th><th>Goes from</th><th>Starts at</th><th>What it stands for</th></tr>
<tr><td>Learners you teach</td><td class="num">10 to 210, in steps of 5</td><td class="num">60</td><td>How many children are in all your classes of the school year.</td></tr>
<tr><td>Classes you handle</td><td class="num">1 to 6</td><td class="num">2</td><td>How many classes you open. One grade per class.</td></tr>
</table></div>
<p>The sliders change nothing by themselves. They only light up or grey out the cards, so a teacher can see which plan is big enough.
The limits that really count are checked on the server, for the website and the phone alike.</p>

<h3>The three plans (the brackets)</h3>
<div class="tw"><table>
<tr><th>Plan</th><th class="num">Price a month</th><th class="num">Classes</th><th class="num">Learner seats</th><th class="num">Generations a week</th></tr>
<tr><td><b>Starter</b></td><td class="num">PHP 149</td><td class="num">1</td><td class="num">35</td><td class="num">5</td></tr>
<tr><td><b>Plus</b></td><td class="num">PHP 299</td><td class="num">3</td><td class="num">105</td><td class="num">10</td></tr>
<tr><td><b>Pro</b></td><td class="num">PHP 499</td><td class="num">6</td><td class="num">210</td><td class="num">20</td></tr>
</table></div>
<p><b>A seat</b> is one learner in your classes of the current school year. <b>A generation</b> is one press of "Generate activities" (it writes up to 5 activities for each level). A failed one is not counted. Generations refill every Monday at midnight, Philippine time, and do not carry over.</p>

<h3>The rule that greys a card</h3>
<p>A plan is <b>too small</b> when its seats are fewer than your learners <b>or</b> its classes are fewer than your classes. The first plan that is not too small gets the "Fits you" tag. Your own plan gets the "Your plan" tag.</p>
<div class="tw"><table>
<tr><th>Learners</th><th>Classes</th><th>Starter</th><th>Plus</th><th>Pro</th><th>Fits you</th></tr>
<tr><td class="num">30</td><td class="num">1</td><td>fits</td><td>fits</td><td>fits</td><td><b>Starter</b></td></tr>
<tr><td class="num">35</td><td class="num">1</td><td>fits (35 of 35)</td><td>fits</td><td>fits</td><td><b>Starter</b></td></tr>
<tr><td class="num">40</td><td class="num">1</td><td>too small (35 seats)</td><td>fits</td><td>fits</td><td><b>Plus</b></td></tr>
<tr><td class="num">15</td><td class="num">2</td><td>too small (1 class)</td><td>fits</td><td>fits</td><td><b>Plus</b> (the live picture above)</td></tr>
<tr><td class="num">105</td><td class="num">3</td><td>too small</td><td>fits (105 of 105)</td><td>fits</td><td><b>Plus</b></td></tr>
<tr><td class="num">110</td><td class="num">3</td><td>too small</td><td>too small (105 seats)</td><td>fits</td><td><b>Pro</b></td></tr>
<tr><td class="num">60</td><td class="num">4</td><td>too small</td><td>too small (3 classes)</td><td>fits</td><td><b>Pro</b></td></tr>
<tr><td class="num">210</td><td class="num">6</td><td>too small</td><td>too small</td><td>fits</td><td><b>Pro</b> (the largest)</td></tr>
</table></div>
<div class="note">No plan is larger than Pro. A teacher with more than 6 classes or more than 210 learners has no plan that fits, and the sliders stop there. That is not built and no teacher has been asked.</div>

{beside(flow([
  'The teacher opens <b>Home</b> and presses <b>Change</b> beside "Plus, 10 of 10 left".',
  'The window opens with the two sliders and three cards.',
  'The teacher moves a slider. The cards grey out or light up at once, with no waiting.',
  'The teacher presses <b>Choose</b> on a card that fits. A button on a greyed card cannot be pressed.',
  'The <b>demo checkout</b> opens: Card, GCash or Maya with pretend money. Nothing is sent to anyone.',
  'The plan is active for <b>30 days</b>. There is <b>no automatic charge</b>.',
  'Home shows "Plus, 10 of 10 left", the classes used, the seats used, and when generations refill.']),
  E.d_plan(), 'Crow\'s foot: one user, at most one teacher record; one teacher, many payments; one teacher, many classes; a class holds many learners, and a learner has zero or one class.')}

<h3>Why it is built this way (the basis)</h3>
<ul>
<li><b>Why pay at all.</b> The panel's revision of December 2026: revenue comes from teachers, by subscription. A parent's payment for a shared activity is meant for the teacher who shared it (the owner's decision, 3 December).</li>
<li><b>Why 35 seats for each class.</b> The class sizes found for Grades 1 to 3 are about 30 learners, with 35 at most. <b>Found by web search only. The DepEd order was not confirmed.</b> Plus is 3 classes of 35 = 105 and Pro is 6 classes of 35 = 210.</li>
<li><b>Why generations are limited.</b> Each press calls the activity writing service run by a teammate (free hosting). The limit keeps it from being overloaded.</li>
<li><b>Why three plans.</b> A ladder of small, middle and large. It is the team's own design.</li>
</ul>
<div class="warn"><b>Say plainly:</b> the prices are <b>samples</b>. No teacher has been asked. The only checkout is the <b>demo checkout with pretend money</b>. Never say "payments work". Say "the plan rules work, with a demo checkout".</div>
<div class="note">A teacher who runs out of seats is told "All 105 learner seats of your Plus plan are used. Choose a bigger plan to add more learners." Nobody already in a class is ever removed.</div>
""", lead='The panel asked: why sliders that feel like a volume knob, what is the bracket for Starter, Plus and Pro, and why does a plan depend on volume?', toc='1. Plan window'))

# ------------------------------------------------------------------------------------------------------ Screen 2: new class
parts.append(sec('newclass', f'Screen 2. New class, and why the school year asks for two dates {NEW} {LIVE}', f"""
{fig('live-new-class.png', 'Live site: "New class", as a teacher with no school year yet sees it. Section, Grade level, then School year: "Type the first and last day."', LIVE)}

{g1('<p>A school year is like a <b>school bag trip</b>. It has a first day (you leave) and a last day (you come home). You do not tell the app "it is the 2026 trip". You tell it the two days, and the app writes the name for you: <b>2026-2027</b>. The name comes from the dates, so the name can never be wrong.</p>')}

<h3>What each box is for</h3>
<div class="tw"><table>
<tr><th>Box</th><th>What it is</th><th>Why</th></tr>
<tr><td><b>Section</b></td><td>The class's name, for example "Sampaguita".</td><td>The owner's decision of 29 November: a class is known by its Section. The old "Class name" box was removed. Older names are kept in <code>former_name</code>.</td></tr>
<tr><td><b>Grade level</b></td><td>Grade 1, 2 or 3.</td><td><b>One grade per class, no exception.</b> A Grade 1 class takes only Grade 1 children, and an activity can only go to its own grade. A teacher with several grades opens one class per grade.</td></tr>
<tr><td><b>School year: first day, last day</b></td><td>Two dates the teacher types.</td><td>DepEd sets each year's dates by order, and they differ from year to year, so one date written into the app cannot be right every year.</td></tr>
<tr><td><b>Focus group</b> (optional)</td><td>A short label such as "Basic Phonics".</td><td>Helps a teacher keep classes with the same focus together. Nothing depends on it.</td></tr>
</table></div>

<h3>"The school year never shows." Where the name appears</h3>
<p>The words <b>"Type the first and last day."</b> are only a hint. That box <b>never changes</b>, even after the dates are typed. The name shows up in a <b>small line under the two dates</b>, and only when <b>both</b> dates are filled in.</p>
<div class="tw"><table>
<tr><th>What the teacher has typed</th><th>The line under the dates says</th></tr>
<tr><td>Nothing, or only one date</td><td>Nothing. The line is hidden.</td></tr>
<tr><td>Both dates, being checked</td><td>"Checking the dates..."</td></tr>
<tr><td>8 June 2026 and 8 April 2027 (a normal length)</td><td>Green: <b>SY 2026-2027</b></td></tr>
<tr><td>1 June 2026 and 31 May 2027 (364 days)</td><td>Yellow: "364 days is long for a school year. Check the dates." <b>The warning takes the line, so the name SY 2026-2027 is not shown</b>, although the dates can still be saved.</td></tr>
<tr><td>A last day before the first day</td><td>Red: "The last day must come after the first day."</td></tr>
</table></div>
<p><b>A teacher who already has a school year sees something else:</b> the School year box is then a drop-down with their own years, for example "SY 2026-2027 (Current)", plus "New school year". Picking one of their years hides the two date boxes. Picking "New school year" shows them again.</p>
<p>{IDEA} Write the name inside the School year box itself once both dates are typed, and keep it there beside any warning. This is a small change to one screen. It needs your yes and a preview first.</p>

<h3>How the app turns two dates into a school year name</h3>
{flow([
  'The teacher types the <b>first day</b> and the <b>last day</b>.',
  'The app checks that both are real dates and the last day comes <b>after</b> the first.',
  'It checks the year <b>ends the year after it starts</b>: 2026 then 2027. If not, it says "A school year ends the year after it starts, like 2026-2027."',
  'It writes the name: the first day\'s year, a dash, the last day\'s year. <b>2026-2027</b>.',
  'It checks the dates do <b>not overlap</b> another school year this teacher already typed.',
  'If the year is shorter than <b>240</b> days or longer than <b>330</b> days it still saves, with a gentle warning: "364 days is long for a school year. Check the dates."',
  'The class is made and shows "SY 2026-2027".'])}

<h3>Where the dates come from (the basis)</h3>
<ul>
<li>DepEd announces the opening and closing of each school year by order: <b>DepEd Order 12, s. 2025</b> for 2025-2026 and <b>DepEd Order 9, s. 2026</b> for 2026-2027. <b>Found by search only. The order texts were not read in full.</b></li>
<li>The teacher types the dates DepEd announced for the year, so the app never carries a date that could be out of date.</li>
<li>The owner approved this on 7 December 2026. It has been live since 8 December. Test: <code>SchoolYearTest</code>.</li>
</ul>

<h3>What if a teacher has an older class with no typed dates</h3>
<p>The class still works. The app takes the year as <b>1 June to 31 May</b> and marks it <b>Estimated</b> until the teacher types the real dates. See the next screen.</p>
<div class="note">An older phone app that sends only a school year name (and no dates) still works, for the same reason.</div>

{beside('<h4>Why dates are typed, and not just a year picked</h4><p>A ready-made list of years ("2026-2027") would not tell the app <b>when</b> the year opens, when move up begins or when the class goes read-only. Two dates carry all of that. After a teacher has typed a year once, they pick it from a list the next time. One school year is one row in <code>school_years</code> for one teacher, and the dates of one teacher may never overlap.</p><p>A class keeps only the <b>name</b> of its school year (text). The app finds the dates by teacher + name. That link is <b>by text, not by a foreign key</b>. It is simple, but the database itself would not stop a class from naming a year that has no row. The app makes the row at the same moment, so this does not happen in practice.</p>',
  E.d_school_year(), 'Crow\'s foot: one teacher types many school years and opens many classes. The dashed line is the link by label text, not by a key.')}
""", lead='The panel asked: the school year never shows, it only says "type the first and last day". What is the basis and the logic behind it?', toc='2. New class'))

# ------------------------------------------------------------------------------------------------------ Screen 3: edit dates
parts.append(sec('dates', f'Screen 3. Edit dates, "Estimated" and "167 days left" {NEW} {LIVE}', f"""
<div class="two">
{fig('live-edit-dates.png', 'Live site: "School year dates" with the app\'s own estimate typed in. Four dates are worked out underneath.', LIVE)}
<div>
<div class="card"><h4>The class header, live</h4>
<p style="font-size:20px;margin:6px 0"><b>Jun 1, 2026 to May 31, 2027</b></p>
<p><span class="tag open" style="background:#fff0dd;color:#a86b00;border-color:#f0dca8">ESTIMATED</span> &nbsp; <b>167 days left</b></p>
<p style="font-size:14px;color:var(--mute)">"Estimated" means the teacher never typed the dates, so the app guessed 1 June to 31 May.</p></div>
</div></div>

{g1('<p>A school year is like a <b>bus ride</b>. It has a first stop and a last stop. Near the end there is a <b>"get ready to change buses" part</b>: the last 30 days. That is when a teacher can send children to the next grade. After the last stop the bus waits <b>60 more days</b> so nobody is stuck. After that the bus is locked, and you can only look inside.</p>')}

<h3>The four dates the window shows</h3>
<div class="tw"><table>
<tr><th>Name</th><th>How it is worked out</th><th>For the live picture</th></tr>
<tr><td><b>Opens</b></td><td>The first day the teacher typed.</td><td class="num">Jun 1, 2026</td></tr>
<tr><td><b>Move-up opens</b></td><td>The last 30 days of the year (the last day counts as one of them).</td><td class="num">May 2, 2027</td></tr>
<tr><td><b>Last day</b></td><td>The last day the teacher typed.</td><td class="num">May 31, 2027</td></tr>
<tr><td><b>Read-only from</b></td><td>The first day after 60 more days. After this nothing can change.</td><td class="num">Jul 31, 2027</td></tr>
</table></div>

<h3>What a teacher may do in each state</h3>
<div class="tw"><table>
<tr><th>Action</th><th>Upcoming</th><th>Current</th><th>Move-up open</th><th>Ended</th><th>Read-only</th></tr>
<tr><td>Open a class, add, move or remove learners</td><td>yes</td><td>yes</td><td>yes</td><td>no</td><td>no</td></tr>
<tr><td>Give or write activities</td><td>no</td><td>yes</td><td>yes</td><td>no</td><td>no</td></tr>
<tr><td>Release learners to the next grade</td><td>no</td><td>no</td><td>yes</td><td>yes</td><td>no</td></tr>
<tr><td>Receive learners who moved up</td><td>yes</td><td>yes</td><td>yes</td><td>no</td><td>no</td></tr>
<tr><td>Change the first and last day</td><td>yes</td><td>yes</td><td>yes</td><td>yes</td><td>no</td></tr>
<tr><td>Archive a class (restore is allowed any time)</td><td>yes</td><td>yes</td><td>yes</td><td>yes</td><td>no</td></tr>
<tr><td>Read everything</td><td>yes</td><td>yes</td><td>yes</td><td>yes</td><td>yes</td></tr>
</table></div>
<p>"Ended" lasts 60 days after the last day. The table is the one the owner approved on 7 December. It lives in <code>config/school_year.php</code>, and the website and the phone both ask the same code, so they cannot disagree.</p>

<h3>Where "167 days left" comes from</h3>
{flow([
  'The app reads <b>today</b> in Philippine time (it was 16 December 2026).',
  'It counts the days from today to the last day, <b>counting today</b>: 16 days left in December, then 31 + 28 + 31 + 30 + 31 for January to May.',
  '16 + 31 + 28 + 31 + 30 + 31 = <b>167</b>.',
  'The number drops by one each day. On the last day it says 1 day left.'])}
<div class="note">For the demo teacher whose dates were typed (8 June 2026 to 8 April 2027) the same count gives <b>114</b> days left.</div>

<h3>Why it says "Estimated"</h3>
<p>The class was made before the dates existed, so nobody typed them. The app does not leave the class without a calendar. It guesses 1 June to 31 May (the numbers are in <code>config/school_year.php</code>) and writes <b>Estimated</b> next to it, so a teacher knows to type the real dates. Pressing <b>Edit dates</b> and saving makes the label disappear.</p>

<div class="warn"><h4 style="margin-top:0">A weak point we found, and should say before the panel does</h4>
<p>The app's own estimate is <b>364 days</b>. The app's own check warns when a year is longer than <b>330</b> days. So when a teacher opens Edit dates on an estimated class, the app warns about <b>its own guess</b>: "364 days is long for a school year. Check the dates." That is what the live picture shows.</p>
<p>If the panel's note "School Year hard-coded" or "No default" meant this estimate, this is the honest answer: it is a fallback for old classes only, it is clearly marked Estimated, and a typed year replaces it. But the warning on it is a small mistake.</p>
<p><b>Fixed on this computer on 16 December, not yet live.</b> On the app's own estimate the line now says: "SY 2026-2027. These are estimated dates. Type your school's first and last day if you know them." A year you type yourself that is unusually long or short still gets the gentle warning.</p>
{OPEN}</div>

{beside('<h4>How the dates are stored</h4><p>The two dates are saved on one row of <code>school_years</code> that belongs to one teacher. A teacher can have several rows (one per school year), but the same label may not be typed twice, and two years of the same teacher may not overlap.</p><p>The state (upcoming, current, move-up, ended, read-only) is <b>never stored</b>. It is worked out from today every time. That is why nothing needs to be run on 1 June, and why a wrong date can simply be edited.</p>',
  E.d_school_year(), 'The same diagram as the New class screen: the dates live in school_years, and the class carries only the label.')}
""", lead='The panel asked: what happens in "Edit dates", and what is behind "Jun 1, 2026 to May 31, 2027, Estimated, 167 days left"?', toc='3. Edit dates and "Estimated"'))

# ------------------------------------------------------------------------------------------------------ Screen 4: learner window
parts.append(sec('learner', f'Screen 4. The learner window {NEW} {LIVE} and {LOCAL}', f"""
<div class="two">
{fig('live-learner-window.png', 'Live site, before. The chip says Instructional level, but "Reading level over time" says "Started at Proficient, now Developing". Two sets of words for one child.', LIVE)}
<div>
{fig('new-learner-window-top.jpg', 'Local app, after, demo child. The chip says Emerging. "Where Nina reads now" says the same.', LOCAL)}
{fig('new-learner-window-bottom.jpg', 'Local app, after. "Started at Non-reader, now Emerging." The line now uses the same words as the chip.', LOCAL)}
</div></div>

{g1('<p>This window is the child\'s <b>report card page</b> that only the teacher sees. At the top is the child\'s name and a <b>name tag</b> for how they read. Further down is a <b>diary</b> of how they changed, a <b>to-do list</b> of words to practise, and a <b>moving box</b> to send the child to another class.</p>')}

<h3>Part by part</h3>
<div class="tw"><table>
<tr><th style="width:24%">Part</th><th>What it means</th><th>Why</th></tr>
<tr><td><b>Chips at the top</b><br>"Emerging" and "Sentences, step 3 of 4"</td><td>The first chip is the level in the Phil-IRI words the teacher knows. The second is the child's step on the four-step path (Letters, Words, Sentences, Stories).</td><td>A teacher works with DepEd's words. A child and a parent see only the four steps.</td></tr>
<tr><td><b>Where the child reads now</b></td><td>The step name and where it came from: "From the first reading check, then updated by each reading."</td><td>So the teacher can see the level is not a guess.</td></tr>
<tr><td><b>What suits the child now</b> and <b>Toward Sentences</b></td><td>The kind of activity that fits, and a counter such as "0 of 3 strong readings so far".</td><td>A child moves up only after <b>3 strong readings of at least 2 different activities</b>, so one good reading never moves a child.</td></tr>
<tr><td><b>Grade history</b></td><td>"New to the system. No prior grade history." or the grades the child came from.</td><td>A new teacher after a promotion sees where the child really stands, instead of starting blind.</td></tr>
<tr><td><b>Reading level over time</b> {NEW}</td><td>"Started at Non-reader, now Emerging." The level before the first reading and the level now.</td><td>Now uses the same words and the same rule as the chip. Before, it showed the older three-tier words (Beginning, Developing, Proficient), which disagreed with the chip.</td></tr>
<tr><td><b>Words to practise</b></td><td>The child's missed words. Each shows what the app heard ("Heard my") and "0 of 3 dots".</td><td><b>One dot a day</b> for a right try. <b>Three dots</b> and the word is learned, so learning takes three different days. A teacher can <b>Remove</b> a word and undo it. "Scores stay the same."</td></tr>
<tr><td><b>Move to another Grade 1 class</b></td><td>A list of the teacher's other classes of the <b>same grade</b>.</td><td>One grade per class. The non-reader and reader rule is checked too (see the levels section).</td></tr>
<tr><td><b>Take the child out of this class</b></td><td>"The account and readings stay." The child keeps their readings, level and family links. The guardians get a "Class Left" notice. The Learner Code adds the child again.</td><td>Archive, not delete: the panel asked for no hard delete.</td></tr>
<tr><td><b>See progress</b></td><td>Opens the child's charts and readings.</td><td></td></tr>
</table></div>

<div class="ok"><b>What the fix did.</b> The owner's screenshot shows the chip "Instructional level" and the line "Started at Proficient, now Developing". Two vocabularies for one child, in one window. Today the line was changed to use the teacher's words and the chip's rule. A test, <code>ReadingLevelNamesTest</code>, pins it: a Grade 2 child placed at Instructional and moved by practice to the Grade 1 story reads "Started at Instructional, now Emerging", the same as the chip.</div>

{beside(flow([
  'The teacher opens <b>Classes</b>, then a class card (for example Section A).',
  'The class window opens with tabs: <b>Learners</b>, <b>Reading groups</b>, <b>Activities</b>.',
  'The teacher taps a child\'s name. The learner window opens on top.',
  'It scrolls from the level, to the history, to the words, to the move and take-out buttons.',
  '<b>See progress</b> opens the charts. <b>Back to class</b> returns to the list.']),
  E.d_learner(), 'Crow\'s foot: a class holds many learners (a learner has zero or one class). A learner has many readings, many checks and many words. Parents and learners are many to many through parent_learners.')}

<h3>Why the learner has a class that may be empty</h3>
<p><code>learners.class_id</code> may be empty. A child can exist without a class: a parent added them, the teacher took them out, or the class was archived. That is why the class end of the line shows "zero or one". It is also why taking a child out of a class never deletes the child.</p>
""", lead='The panel asked: what is in this window, and what changed?', toc='4. Learner window'))

# ------------------------------------------------------------------------------------------------------ Rename
parts.append(sec('rename', f'The new level word: Frustration becomes Emerging {NEW} {LOCAL}', f"""
<div class="warn"><b>Why.</b> The panel said that "Frustration" is a bad word to read beside a child's name: it is very literal, and it sounds like a fault of the child.
We agree. The word comes from the Phil-IRI manual (DepEd Order 14, s. 2018). We changed <b>only the word the teacher sees</b>.</div>

{g1('<p>Nobody wants a name tag that says "Angry". The old word said how the <b>book</b> felt to the child, but it read like how the child <b>is</b>. The new word is a friendly name for "just starting to get it". The numbers did not change. Only the sticker did.</p>')}

<h3>The new names</h3>
<div class="tw"><table>
<tr><th>Phil-IRI (manual)</th><th>What a teacher sees now</th><th>Word reading score</th><th>Comprehension score</th></tr>
<tr class="c-non"><td>Non-reader</td><td><b>Non-reader</b></td><td colspan="2">The first check did not get past the letters or the words</td></tr>
<tr class="c-emg"><td>Frustration</td><td><b>Emerging</b> {NEW}</td><td>under 90 percent</td><td>under 59 percent</td></tr>
<tr class="c-ins"><td>Instructional</td><td><b>Instructional</b></td><td>90 to 96 percent</td><td>59 to 79 percent</td></tr>
<tr class="c-ind"><td>Independent</td><td><b>Independent</b></td><td>97 percent or more</td><td>80 percent or more</td></tr>
</table></div>
<p>These edges were tested in the code: 96.9 is Instructional, 97 is Independent, 89.9 is Emerging (word reading), and 80, 79.9, 59 and 58.9 land on the matching band for comprehension.</p>

<h3>Why "Emerging" and not another word</h3>
<div class="tw"><table>
<tr><th>Word we looked at</th><th>Verdict</th></tr>
<tr><td>Needs support</td><td><b>Not used.</b> It is already the Alerts word for a child with three low readings in a row. A level and an alert with the same name would mix up two different things, because a child at the Independent level can still get that alert.</td></tr>
<tr><td>Developing</td><td><b>Not used.</b> It is already one of the stored mastery names (Beginning, Developing, Proficient). It would be a third meaning for one word.</td></tr>
<tr><td><b>Emerging</b></td><td><b>Chosen.</b> It is used nowhere else in the app, it reads as a way forward (Non-reader, Emerging, Instructional, Independent) and not as a fault.</td></tr>
</table></div>
<div class="note">The word is the team's choice. It was not taken from a source. It is <b>one line</b> in <code>config/reading_levels.php</code>, so if the adviser or the panel prefers another word, it changes everywhere on the website by editing that line, plus one matching line in the phone app. A test fails if the two drift apart.</div>

<h3>Where it changes</h3>
<ul>
<li>The class cards ("2 Non-reader, 2 Emerging, 2 Instructional") and the class window pills.</li>
<li>The reading groups: the first group is titled "Needs most support" and reads "Non-reader and Emerging".</li>
<li>The learner window chip and "Where the child reads now".</li>
<li>The "Reading level over time" line.</li>
<li>Analytics (the Reading levels bar) and the first reading check record.</li>
<li>The public <b>How it works</b> page. It says once: "The manual's own word for that level is Frustration; the panel found that word harsh beside a child's name, so our screens say Emerging." So the adviser and a teacher who knows the manual can see which level is meant.</li>
<li>The phone app's teacher screens (the same word, kept as one constant). The type check passes. It has not been tried on a real phone and is in no APK.</li>
</ul>
{fig('new-reading-groups.jpg', 'Local app. Reading groups for Section A: "Needs most support, Non-reader and Emerging", then Instructional, then Independent.', LOCAL)}

<h3>What did not change on purpose</h3>
<ul>
<li><b>No number.</b> The 97 and 90, and the 80 and 59, are Phil-IRI's. The 90 and 70 of the movement rule are the team's own. All stay.</li>
<li><b>The internal key</b> <code>frustration</code> in the code and the database. Renaming a stored key would touch data for no gain.</li>
<li><b>Children and parents never saw this word.</b> A child sees four steps. A parent sees the same four steps, and "Easy, Just right, Too hard for now". A test makes sure "Emerging" never appears on a parent screen.</li>
<li><b>The Terms of Use</b> still list the old word in one sentence. It is legal wording, so changing it is the owner's decision and probably needs a new legal version number (now 2026-12-07.2). {OPEN}</li>
</ul>
""", lead='The panel asked for a different word instead of Frustration, and for it to be applied everywhere.', toc='The word: Emerging'))

# ------------------------------------------------------------------------------------------------------ Levels
parts.append(sec('levels', f'How a child\'s level is decided {NEW} {LIVE}', f"""
<p>This is the crucial part, so it goes slowly. There are <b>two moments</b>: the <b>first reading check</b> (once, to place the child) and <b>every later reading</b> (to move the child up or down).</p>

{g1('<p>Imagine a <b>staircase with 7 steps</b>. Step 0 is naming letters. Step 6 is reading a long story. On the first day, a helper (the first check) walks the child up the stairs, asking them to read at each step, until the steps get too hard. That is where the child starts. After that, the child climbs <b>one step at a time</b>, and only after <b>three good tries</b>. Slipping back needs <b>two poor tries in a row</b>.</p>')}

<h3>The staircase (the reading ladder)</h3>
<div class="tw"><table>
<tr><th>Step (rung)</th><th>What the child reads</th><th>The child's four steps</th><th>Fewest words that count as proof to leave this step</th></tr>
<tr class="c-non"><td class="num">0</td><td>Names letters</td><td>1. Letter Explorer</td><td class="num">4</td></tr>
<tr class="c-emg"><td class="num">1</td><td>Short words (cat, map, sun)</td><td>2. Word Builder</td><td class="num">6</td></tr>
<tr class="c-emg"><td class="num">2</td><td>Short sentences of familiar words</td><td rowspan="2">3. Sentence Reader</td><td class="num">10</td></tr>
<tr class="c-ins"><td class="num">3</td><td>Longer sentences</td><td class="num">17</td></tr>
<tr class="c-ins"><td class="num">4</td><td>A story of about 30 words (the Grade 1 story)</td><td rowspan="3">4. Story Reader</td><td class="num">27</td></tr>
<tr class="c-ind"><td class="num">5</td><td>A story of about 60 words (the Grade 2 story)</td><td class="num">45</td></tr>
<tr class="c-ind"><td class="num">6</td><td>A story of about 100 words (the Grade 3 story)</td><td>top step</td></tr>
</table></div>
<p>Cell colours show the level a step usually gives (Non-reader, Emerging, Instructional, Independent). The shown level also depends on the child's own grade, as explained below.</p>

<h3>Moment 1. The first reading check</h3>
<p>Built from the Phil-IRI 2018 manual, read in full by the team. A curated bank of texts. <b>Not</b> written by the AI. Every child does the same order, and it ends when the level is known.</p>
{flow([
  '<b>Ten letters.</b> The child names them. <b>7 of 10 or more</b> goes on. Fewer ends the check: <b>Non-reader</b>, practice starts on Letter Explorer.',
  '<b>Ten words.</b> The child reads ten short words. The same line: 7 of 10 goes on. Fewer ends the check: <b>Non-reader</b>, practice starts on Word Builder.',
  '<b>Stories, lowest first.</b> A Grade 1 story, then Grade 2, then Grade 3. After each story the child answers <b>5 questions</b> (2 about what the story says, 2 that need thinking, 1 asking for the child\'s view). Tara reads each question aloud.',
  'For each story, the app works out a <b>word reading score</b> and a <b>comprehension score</b>, and takes <b>the lower of the two</b> (Phil-IRI Table 8).',
  'An <b>Independent</b> or <b>Instructional</b> story goes on to the next story. An <b>Emerging</b> story, or the Grade 3 story, <b>ends</b> the check.'])}

<h3>The two scores of one story (Phil-IRI Table 7)</h3>
<div class="tw"><table>
<tr><th>Score</th><th>How it is worked out</th><th>Independent</th><th>Instructional</th><th>Emerging</th></tr>
<tr><td><b>Word reading</b></td><td>(words in the story minus the words missed) divided by the words in the story, times 100</td><td class="num">97 or more</td><td class="num">90 to 96</td><td class="num">under 90</td></tr>
<tr><td><b>Comprehension</b></td><td>questions answered right divided by 5, times 100</td><td class="num">80 or more</td><td class="num">59 to 79</td><td class="num">under 59</td></tr>
</table></div>

<h3>Worked examples, step by step</h3>
<div class="two">
<div class="card"><h4>Mia, Grade 1</h4>
<ol>
<li>Letters: 9 of 10. That is 90 percent, so she goes on.</li>
<li>Words: 8 of 10. That is 80 percent, so she goes on.</li>
<li>Grade 1 story, 30 words, 2 missed: (30 minus 2) / 30 = 93.3. Word reading: <b>Instructional</b>. Questions: 4 of 5 = 80. Comprehension: <b>Independent</b>. The lower one is <b>Instructional</b>. She goes on.</li>
<li>Grade 2 story, 60 words, 8 missed: 52 / 60 = 86.7. <b>Emerging</b>. Questions: 2 of 5 = 40, <b>Emerging</b>. The check ends.</li>
</ol>
<p><b>Level shown:</b> the level on the story of her own grade (Grade 1): <b>Instructional</b>. <b>Practice starts</b> on the hardest story that was not Emerging: the Grade 1 story, <b>Story Reader</b>.</p></div>
<div class="card"><h4>Ben, Grade 1</h4>
<ol>
<li>Letters: 6 of 10. That is 60 percent, under the 70 percent line.</li>
<li>The check ends at once.</li>
</ol>
<p><b>Level shown:</b> <b>Non-reader</b>. <b>Practice starts</b> on <b>Letter Explorer</b>.</p>
<h4 style="margin-top:14px">Dina, Grade 1</h4>
<ol>
<li>Letters and words are fine.</li>
<li>Grade 1 story, 30 words, 6 missed: 24 / 30 = 80. <b>Emerging</b>. The check ends.</li>
</ol>
<p><b>Level shown:</b> <b>Emerging</b>. <b>Practice starts</b> on short sentences, <b>Sentence Reader</b>, because even the Grade 1 story was Emerging.</p></div>
</div>
<p>The child sees none of this. A child sees <b>no score</b>, only a step name and a friendly screen.</p>

<h3>Moment 2. Every later reading</h3>
<table>
<tr><th>Rule</th><th>The number</th><th>Whose number</th></tr>
<tr><td>A reading counts as <b>strong</b> at</td><td class="num">90 percent or more</td><td>The line the app has always used. It is the bottom of Phil-IRI's Instructional band.</td></tr>
<tr><td>To <b>move up one step</b></td><td class="num">3 strong readings, from at least 2 different activities, among the last 5, all after the last move</td><td>The team's own. Reading programmes decide on repeated evidence, not on one reading.</td></tr>
<tr><td>A reading is <b>long enough to count</b></td><td class="num">at least 4, 6, 10, 17, 27, 45 words, for steps 0 to 5</td><td>The team's own: about 60 percent of the words that step reads comfortably. Reading three words perfectly proves nothing about sentences.</td></tr>
<tr><td>A reading is <b>weak</b> at</td><td class="num">under 70 percent</td><td>The team's own.</td></tr>
<tr><td>To <b>move down one step</b></td><td class="num">2 weak readings in a row, after the last move</td><td>The team's own.</td></tr>
</table>
<div class="note">Why one reading never moves a child: before, a single good reading of six words made a child a "Sentence Reader" on the spot. A good reading shows the child read <b>that text</b> well. It does not show they own the step.</div>

<h4>A worked example: Nina, Grade 1, on step 2 (short sentences)</h4>
<ol>
<li>Her teacher gives three different activities of short sentences. Each is at least <b>10 words</b> (the line for step 2).</li>
<li>Reading 1: 92 percent. Strong. The learner window says "1 of 3". Reading 2: 85 percent. Not strong. Reading 3: 95. Strong, "2 of 3". Reading 4: 91. Strong, "3 of 3", from at least 2 activities.</li>
<li>The fourth reading finishes the set, so <b>that</b> reading moves her to step 3. The summary says "moved up to Sentence Reader".</li>
</ol>

<h3>How the level name follows the grade after a move</h3>
<p>After practice moves a child, the name is worked out from the step and the child's <b>own grade</b>, the way Phil-IRI reads a learner's levels (manual pages 10 to 11). This rule is the team's, built on Phil-IRI's.</p>
<div class="tw"><table>
<tr><th>Step</th><th>Name</th></tr>
<tr><td>Letters or words (0 or 1)</td><td>Non-reader</td></tr>
<tr><td>Sentences (2 or 3)</td><td>Emerging</td></tr>
<tr><td>A story <b>of the child's own grade</b> (step 4 for Grade 1, 5 for Grade 2, 6 for Grade 3)</td><td>Instructional</td></tr>
<tr><td>A story of a <b>higher</b> grade</td><td>Independent</td></tr>
<tr><td>A story of a <b>lower</b> grade</td><td>Emerging</td></tr>
</table></div>

<div class="warn"><h4 style="margin-top:0">Two level rules: mostly joined, one left</h4>
<p><b>Fixed on this computer on 16 December:</b> the chip, the line "Reading level over time", the "moved up" alert and the message after a reading now use one rule, the one above with the child's grade.</p>
<p><b>Left on purpose:</b> the test that stops a class from mixing non-readers with readers still goes by the step alone. Changing it changes who can join a class, so it is the owner's call. {OPEN}</p></div>

<h3>The basis, in one place</h3>
<ul>
<li><b>Phil-IRI Manual 2018 (DepEd Order 14, s. 2018), read in full by the team:</b> the word reading score, the miscues that count (Table 4), the comprehension score, the levels (Table 7, adapted from Johnson, Kress and Pikulski, 1987), the lower of the two (Table 8), starting below the child's grade and going up a passage at a time, and 5 to 8 questions of three kinds.</li>
<li><b>CRLA</b> (DepEd, Grades 1 to 3): 10 items for the first task, and 7 to 10 right goes to the harder task. Read in a 2022 division orientation deck found by search, not in the official guide.</li>
<li><b>Ours, not Phil-IRI's:</b> the letters and words parts, leaving out words the checker did not hear clearly, the step ladder, the rule of three strong readings, the minimum words, and the 70 percent line.</li>
<li><b>An honest limit, say it first if asked.</b> One source found by search says the 2018 Phil-IRI manual is written for Grades 3 to 6, and the manual and the order were not opened. So using its lines on Grades 1 to 3 is the team's own adaptation, not the official test.</li>
</ul>
""", lead='The panel asked: how is the level decided, what is the rubric, and what is the breakdown?', toc='How a level is decided'))

# ------------------------------------------------------------------------------------------------------ Scoring
parts.append(sec('score', f'How one reading is scored {LIVE}', f"""
{g1('<p>The child reads a page out loud. A listening helper (the speech service) writes down every word it hears. The app lays the heard words beside the page, word by word, like checking a spelling test. Each word is <b>right</b>, <b>wrong</b>, <b>skipped</b>, or <b>"not sure"</b> (the helper did not hear it clearly, so the child is not marked wrong).</p>')}

<h3>Step by step</h3>
{flow([
  'The child reads. The recording goes to the speech service (Vosk, run by a teammate). It is scored in the background and then <b>deleted</b>.',
  'The service says, for each word of the page: right, a different word said (substitution), skipped (deletion), or an extra word added (insertion).',
  '<b>Same-sound words and numbers</b> are treated as right (<code>SpeechNormalizer</code>), and letter names the recognizer writes as other words are repaired (<code>LetterNames</code>).',
  '<b>"Not sure":</b> a wrong word heard below <b>0.50</b> confidence is left out of the score, the word bank and the alerts. This can cover at most <b>25 percent</b> of the page, so it can never hide a reading that is mostly wrong. A skipped word is never "not sure".',
  'The score is <b>right words divided by the words counted</b>, times 100. Extra words the child added do not lower it.',
  'The reading is saved. The level rules above run. Notices are written.'])}

<h3>A worked example (checked against the real code)</h3>
<p>A page of <b>20 words</b>. The child reads 16 right, skips 2, and says 2 wrong words that the helper heard with low confidence (0.3).</p>
<div class="kpi">
<div><b>16</b><span>words right</span></div>
<div><b>2</b><span>skipped</span></div>
<div><b>2</b><span>not sure (left out)</span></div>
<div><b>88.89</b><span>percent (16 divided by 18)</span></div>
</div>
<p>Without the "not sure" rule it would have been 16 of 20 = 80 percent. The two uncertain words are not counted against the child. The child's screen says "16 of 20 words read right" and "Not sure: 2". The points are half the percent, rounded: <b>44</b>.</p>

<h3>What is stored</h3>
<ul>
<li>Every word with what was heard (<code>reading_sessions.word_feedback</code>), the counts of skipped, wrong and extra words, the accuracy, and the step before and after (<code>rung_before</code>, <code>rung_after</code>).</li>
<li>A reading under <b>70 percent</b> is <b>flagged</b> for extra support. Both the teacher and the parents get a notice.</li>
<li>Missed words go to the child's word bank (My words), one entry per word.</li>
</ul>
<div class="warn"><b>Say plainly:</b> the settings (0.50, 25 percent, 90, 70) were set with <b>synthesized voices</b>, not children. They are first guesses in <code>config/reading.php</code> and <code>config/progression.php</code>. The first test with real children's recordings will change some of them. A children's voice makes the recognizer write other words. Reading-api's own "constrain vocabulary" option was tested and <b>rejected</b>, because it forgives real mistakes.</div>
""", lead='The panel asked about the scoring and its breakdown.', toc='How a reading is scored'))

# ------------------------------------------------------------------------------------------------------ Notices
parts.append(sec('notify', f'What the child, the parent and the teacher see, and what we could add {LIVE} and {IDEA}', f"""
<p>One reading produces <b>three different pictures</b>, on purpose. Each person sees the same truth in words that fit them.</p>

<div class="three">
<div class="card"><h4>The child {LIVE}</h4>
<p>"Great reading, Nina!" The story title. <b>"Words read right: 16 of 20".</b> "Not sure: 2" (only if there were any). <b>"+44 Points".</b></p>
<p>A level line only when something happens: "Level up! You are now a Sentence Reader", or "Growing: 1 of 3".</p>
<p><b>Never</b> a percent, a sad face or a discouraging word. A move down is never announced to a child.</p></div>
<div class="card"><h4>The parent {LIVE}</h4>
<p>A notice: "Nina read &quot;Sounds at the Pond&quot; with 92% accuracy, and moved up to Sentence Reader."</p>
<p>The parent sees the child's <b>four steps</b>, never the school's level words.</p>
<p><b>"Why this step"</b> shows each score and how it was worked out, in plain words: Easy, Just right, Too hard for now.</p>
<p>A reading under 70 percent also sends "needs attention" to the parent.</p></div>
<div class="card"><h4>The teacher {LIVE}</h4>
<p>The same notice in the school's words: "...moved up to Sentence Reader (step 3), now at the Instructional level."</p>
<p>Alerts, with the evidence: <b>needs support</b> (three readings under 70, or the latest flagged), <b>ready to move up</b> (three at 90 or more), <b>gone quiet</b> (7 days), <b>just starting to read</b>.</p>
<p>The full record of the first check: miscues by kind, questions by kind, speed.</p></div>
</div>

<h4>Why the child sees no percent</h4>
<p>It is the team's design: a 6 year old does not need a number, and a number can feel like a grade on a child. Percentages and speed are for the teacher and the parent, who can use them. The adviser has not asked for a different rule.</p>

<h3>The discussion: a notification about the calculation {IDEA}</h3>
<p>The owner asked how the child, and the parent, see how a score was calculated, and whether the teacher should be told too. Here is what exists and what could be added. <b>Nothing below is built. Under the owner's rule, any visible change gets a real preview first.</b></p>
<div class="tw"><table>
<tr><th>Option</th><th>What it is</th><th>Who</th><th>Size</th><th>Our view</th></tr>
<tr><td><b>A. "How was this worked out?"</b> under a reading</td><td>A small window with: words right out of words, not sure, the percent, and in one sentence what it means for the next step. It reuses the saved word by word data, in the same style as "Why this step".</td><td>Parent (child's four-step words) and teacher (Phil-IRI words)</td><td>Small to medium</td><td><b>Recommended first.</b> It answers the panel's question directly.</td></tr>
<tr><td><b>B. A teacher notice when a child moves down a step</b></td><td>The reading summary already says "was moved back ... for more practice". This would be its own alert.</td><td>Teacher</td><td>Small</td><td>Optional. Check first whether the summary is enough.</td></tr>
<tr><td><b>C. Show the child a picture of the calculation</b></td><td>For example 16 stars out of 20 words.</td><td>Child</td><td>Medium</td><td>"Words read right: 16 of 20" already does this. Anything more adds a screen for a child.</td></tr>
<tr><td><b>D. Phone or text message alerts</b></td><td>A push or an SMS.</td><td>Parent, teacher</td><td>Large</td><td>Not planned. <b>SMS was never built</b>; the manuscript mentions it in many places and the manuscript fixes are with the writer.</td></tr>
</table></div>
{beside('<h4>What a notice is</h4><p>A notice is one row in <code>notifications</code> for <b>one person</b> (<code>recipient_user_id</code>) about <b>one child</b> (<code>learner_id</code>). One reading can write one row for the teacher and one for each parent, each with its own wording. That is how the teacher can read "Instructional level" while the parent reads "Sentence Reader" about the same reading.</p><p>An alert the teacher marks as "handled" is one row in <code>teacher_alert_actions</code>. Its unique rule (teacher + child + kind) means the same alert cannot be handled twice.</p>',
  E.d_alerts(), 'Crow\'s foot: one user receives many notices; one child is the subject of many notices; one teacher handles many alerts, and one child can have many handled alerts.')}
{OPEN}
""", lead='The panel asked how the child sees the calculation, and whether to notify the teacher too.', toc='Child, parent, teacher'))

# ------------------------------------------------------------------------------------------------------ Practice words
parts.append(sec('practice', f'Practice words and the topic list in the database {NEW} {LOCAL}', f"""
<p>This answers the panel's comment that practice material should not be hard-coded. The starter words (60), the starter sentences (43) and the five topics (animals, food, family, vehicles, nature) were typed lists in the code. They are now rows in three tables.</p>
{g1('<p>Before, the word list was <b>written on the classroom wall</b>. To change one word you had to repaint the wall. Now it is a <b>notebook</b>. The teacher can add words for their own class, the Admin can fix the shared list, and every change is written down in the Admin\'s activity log.</p>')}

{beside(flow([
  '<b>A teacher</b> opens <b>Practice</b> in the menu and adds, removes or re-topics their <b>own</b> words and sentences. At most 200 words and 100 sentences. A word is 3 to 10 letters, a sentence is 3 to 12 words.',
  'A teacher can <b>hide</b> a starter item for their class and bring it back. It does not change anyone else\'s class.',
  '<b>The Admin</b> (website only) edits the starter set and the topic list, and records for each topic <b>which expert it was chosen with</b>: name, role, date.',
  'A topic is <b>draft</b> (the team\'s draft), <b>waiting</b> or <b>confirmed</b>. Today all five are <b>draft</b>.',
  'A game fills a round in this order: the child\'s missed words, pattern words, the teacher\'s class words, words of the topics the parent ticked, then the starter set.']),
  E.d_practice(), 'Crow\'s foot: an item has zero or one teacher (empty means it is a starter item). A teacher can add many items and hide many. The topic link is by the key text, drawn dashed.')}

<div class="warn"><b>What is not finished and only a person can do.</b> Which starter word belongs to which topic is a sample the team picked. The topics must be chosen <b>with a reading expert</b>, and recorded on the Admin page. The first reading check, Sound Hunt, the syllable words and the six Bookshelf stories stay in files on purpose, because they are tied to Phil-IRI and to recorded sounds. {OPEN}</div>
<div class="note">The phone app has the API for this but no teacher screen yet, and the changed game code type checks but was not tried in any phone build.</div>
""", lead='From the panel\'s handwritten comments of 16 December.', toc='Practice words and topics'))

# ------------------------------------------------------------------------------------------------------ Q&A
QA = [
 ('Why sliders instead of typing numbers?', 'A teacher does not have to know the plan limits. They describe their job (how many children, how many classes) and the screen shows the smallest plan that fits. It is also faster on a phone.'),
 ('Why is a class 35 seats?', 'The class sizes found for Grades 1 to 3 are about 30 learners, with 35 at most. That was found by web search. The DepEd order was not confirmed.'),
 ('Are PHP 149, 299 and 499 real prices?', 'No. They are samples and no teacher has been asked. The only checkout is a demo with pretend money.'),
 ('What if a teacher goes over their seats?', 'They cannot add another learner and are told to choose a bigger plan. Nobody already in a class is removed.'),
 ('Why does the school year not have a fixed date?', 'DepEd announces each year\'s dates by order and they change. A date written in the app would soon be wrong, so the teacher types the dates DepEd announced.'),
 ('Why 30 days for move up and 60 days after the last day?', 'They are the team\'s own choices and are in config/school_year.php. DepEd sets the real dates each year. We say that on the How it works page.'),
 ('What is "Estimated"?', 'A fallback for older classes made before the dates existed. The app guesses 1 June to 31 May until the teacher types the dates. It is clearly labelled, and one save replaces it.'),
 ('Why did you change the word Frustration?', 'The panel found it harsh beside a child\'s name. Only the word changed. Every number is still Phil-IRI\'s. The manual\'s word is still named once on the How it works page.'),
 ('Is Emerging from DepEd?', 'No. It is the team\'s choice. It can be changed with one line in a config file if the adviser or the panel prefers another word.'),
 ('Why does a child not see a score?', 'A 6 year old does not need a number. The teacher and the parent see the numbers and can use them. This is the team\'s design.'),
 ('If a child reads perfectly once, why do they not move up?', 'A good reading shows the child read that text well, not that they own the step. It takes three strong readings of at least two different activities.'),
 ('What if the microphone mis-hears a word?', 'A wrong word that was heard with low confidence is "not sure", and it is left out of the score. That covers at most 25 percent of a page, so it cannot hide a reading that is mostly wrong.'),
 ('Did you train an AI on children?', 'No. Nothing was trained and there is no dataset of children\'s recordings. The AI parts are a speech service, an activity writing service and a recommender, all run by a teammate, plus written rules in our code.'),
 ('Has it been tested with real children?', 'No. It was only tried with computer voices. A test with real children, a microphone and a class is still to do. The numbers were set without real recordings.'),
 ('Who decides the topics for practice?', 'A reading expert, with the team. The Admin page records who it was. Today all five topics are the team\'s draft.'),
 ('Can a teacher change a child\'s level by hand?', 'The level comes from the check and the readings. A teacher can move a child to another class and can remove a practice word. A hand-set level is not built.'),
]
qa_html = '<dl class="qa">' + ''.join(f'<dt>{q}</dt><dd>{a}</dd>' for q, a in QA) + '</dl>'
parts.append(sec('ownpicture', f'A teacher\'s own photo on a story {NEW} {LOCAL}', f"""
<p><b>Short story.</b> Teacher Ana writes a story about the school garden. The built-in symbols have a flower, but not <i>their</i> garden. Teacher Ana adds a photo of it. Ben, in Grade 1, sees that photo while he listens and practises. When he reads for real, the photo is gone, so it cannot help him guess.</p>
<h3>Steps</h3>
{flow(['Open the story, then <b>Change</b> under "Picture for the child".', 'Choose <b>My own picture</b>, then a photo from the computer or phone.', 'Move and zoom it inside the square. The three sizes a child sees are shown.', 'Tick: the picture is mine or I may use it, and it shows no child\'s face and no name.', '<b>Use this picture</b>. Only that class and their parents can open it.'])}
{fig('new-own-frame.jpg', 'Local app, demo data. Framing the picture, with the three sizes a child sees and the box to tick.', LOCAL)}
{fig('new-own-window.jpg', 'Local app. The story window afterwards: "My own picture. Only your class sees it."', LOCAL)}
{fig('new-own-child-laptop.jpg', 'Local app, the child on a laptop, step 1 Listen. The picture is gone on step 3, the reading that counts.', LOCAL)}
<div class="phones">
{fig('new-own-child-phone.jpg', 'The same on a phone browser.', LOCAL, 'phone')}
{fig('new-own-bookshelf.jpg', 'My Bookshelf: the finished story wears the picture.', LOCAL, 'phone')}
</div>
{fig('new-own-share.jpg', 'Local app. Sharing is stopped while the story has the teacher\'s own picture.', LOCAL)}
<div class="phones">
{fig('new-app-chooser.jpg', 'Phone app, shown in a browser. Choosing a photo. On a real phone the phone\'s own cropper opens first; it cannot be shown here.', LOCAL, 'phone')}
{fig('new-app-child.jpg', 'Phone app, shown in a browser. The child\'s story.', LOCAL, 'phone')}
</div>
<h3>The rules, and why</h3>
<div class="tw"><table>
<tr><th>Rule</th><th>Why</th></tr>
<tr><td>A story only, never the first reading check</td><td>The check must measure reading, not guessing from a picture.</td></tr>
<tr><td>Never on the reading that counts</td><td>Same reason. It is the rule the built-in pictures already follow.</td></tr>
<tr><td>Never on a shared activity</td><td>A shared activity is the same activity for every family that unlocks it, so a school photo would travel to strangers.</td></tr>
<tr><td>No child\'s face and no name</td><td>Data Privacy Act: a child\'s photo needs the parent\'s consent, and this screen does not ask parents.</td></tr>
<tr><td>Saved again, small (long side 640 pixels)</td><td>The database is free and small, and saving again drops hidden details such as where the photo was taken.</td></tr>
<tr><td>At most 50 per teacher</td><td>So one account cannot fill the database. The team chose the number; it is in the settings.</td></tr>
</table></div>
<h3>The table behind it</h3>
<p><code>activity_photos</code> holds one picture per activity (the picture itself, as text). <code>activities.photo_version</code> is a marker: empty means no own picture, and it changes whenever the picture changes.</p>
<p><b>Honest limit.</b> Nothing looks at the picture. The tick box is the only safeguard, and there is no screen for the Admin to see or remove pictures yet.</p>
""", lead='The panel asked for pictures that feel alive. Built 16 December on this computer; not on the live site until the owner says so.', toc='A teacher\'s own picture'))

parts.append(sec('round16', f'Small fixes of 16 December {NEW} {LOCAL}', f"""
<div class="tw"><table>
<tr><th>What was wrong</th><th>Now</th></tr>
<tr><td>A summary after a reading could say a child was "now at the Instructional level" while the teacher\'s chip said Emerging.</td><td>The chip, the "moved up" alert, the message and the level over time line use one rule (the child\'s own grade). The rule that keeps non-readers and readers in separate classes still goes by the step, unchanged.</td></tr>
<tr><td>The reading check record still showed the manual\'s word "Frustration" in a note.</td><td>It says Emerging. The How it works page still names the manual\'s word once.</td></tr>
<tr><td>A school year left on the app\'s default dates (1 June to 31 May) was warned about as if the teacher had typed a wrong date.</td><td>It says the dates are estimates and asks for the real ones, and names the school year.</td></tr>
<tr><td>On a small laptop screen, a story with a picture pushed the microphone below the screen. This was already true on the live site with built-in pictures.</td><td>Tara and the picture get smaller on short screens, so the button stays in view.</td></tr>
<tr><td>Phone app</td><td>Version 0.7.2 is built for testing. It has not been tried on a real phone.</td></tr>
</table></div>
{fig('new-short-before.jpg', 'Before: on a 1366 by 660 screen the microphone is cut off under "Skip".', LOCAL)}
{fig('new-short-after.jpg', 'After: the same screen, with the microphone on it.', LOCAL)}
{fig('new-estimate-note.jpg', 'School year dates left on the app\'s estimate now say so.', LOCAL)}
""", toc='Small fixes of 16 December'))

parts.append(sec('qa', 'Questions the panel may ask, with short answers', qa_html, lead='Short, honest answers in plain words. Where the answer is "we do not know yet", say that.', toc='Questions and answers'))

# ------------------------------------------------------------------------------------------------------ Commit and merge
parts.append(sec('commit', f'The commit and merge plan {OPEN}', f"""
<div class="warn"><b>All of the work of 16 December is committed on this computer. Nothing is pushed or merged, so the live site is unchanged.</b> Under the project rules, nothing is committed, pushed or merged without the owner's explicit word. The first plan of 16 December was that nothing goes live before the re-demo.</div>

<h3>Where things stand</h3>
<div class="tw"><table>
<tr><th>Branch</th><th>At</th><th>Meaning</th></tr>
<tr><td><code>mobile-app</code> (daily work)</td><td><code>c43b52b</code> (latest code and tests), then the commit with its documents</td><td>Where the work is. Only on this computer: GitHub still has <code>6cce195</code>.</td></tr>
<tr><td><code>claude/admin-dashboard-approvals-62dcd0</code> (the live branch)</td><td><code>6cce195</code></td><td>The only branch Render deploys. Every push rebuilds the live site.</td></tr>
</table></div>

<h3>The second round, committed later on 16 December</h3>
<ul>
<li>A teacher's own photo on a story (website, phone code, migration <code>2026_12_16_000200</code>, the legal pages, version 2026-12-16).</li>
<li>The small fixes of 16 December and the phone version 0.7.2.</li>
<li>This guide's new pages and pictures, and the diagram with 36 tables (in the documents commit).</li>
</ul>
<p>The full test suite on this code: <b>1233 passed, 0 failed</b>.</p>

<h3>The first round</h3>
<ol>
<li><b>Practice material and the topic list in the database.</b> Migration <code>2026_12_16_000100</code> (also seeds), <code>PracticeMaterial</code> and its rules, the teacher and Admin pages, the phone API, the game changes (website and phone code), the new tests.</li>
<li><b>The level word Emerging.</b> <code>config/reading_levels.php</code>, the rule and view changes, the phone constant, the corrected "Reading level over time" line, the tests (<code>ReadingLevelNamesTest</code>).</li>
<li><b>Documents.</b> The study kit correction, the ERD redrawn (36 tables, 53 keys), CLAUDE.md, this guide.</li>
</ol>
<p>Because CLAUDE.md, the How it works page and the study kit were edited for both code changes, each round has <b>one commit for the code and tests, and one commit for the documents</b>, each with a message that lists the changes. Splitting them further would need hand-picking lines inside shared files, which is easy to get wrong.</p>

<h3>The steps, in order, each needing the owner's word</h3>
{flow([
  '<b>Done: the owner said "commit".</b> Two commits on <code>mobile-app</code>. Nothing is pushed.',
  '<b>Done: the owner said "commit" again</b> for the picture work and the fixes. Still nothing pushed.',
  '<b>Done: the full test suite ran on all of it.</b> 1233 passed, 0 failed.',
  '<b>Owner says "merge to live".</b> Fast forward the live branch to <code>mobile-app</code>. Tests must pass on the merged code first.',
  '<b>Push.</b> Render rebuilds. The site sleeps and wakes in about a minute. The start command runs <code>migrate --force</code>, so the two new migrations run on the real database then.',
  '<b>Check from outside:</b> the home page, the sign in pages, <code>/how-it-works</code> says Emerging, and the Render deploy log shows no "Unable to respect the PHP_CLI_SERVER_WORKERS" and no "Instance failed". The owner signs in and looks (no accounts are created on the live site).',
  '<b>Phone:</b> a new APK only when the owner asks, and first say what it contains. Do not send or install anything for the owner.'])}

<div class="warn"><h4 style="margin-top:0">The one real risk of going live</h4>
<p>The two new migrations have only been run on a local SQLite file and on tests. They have <b>never</b> been run on TiDB Cloud, the live database. If it fails there, the start command stops, and the site may not come back. This is the reason to push when there is time to watch the deploy and, if needed, put things back, <b>and not minutes before a demo</b>.</p></div>

<div class="note">The GitHub repository is <b>public</b>. A push also publishes this guide, with its screenshots (demo and made-up data) and its questions and answers, where anyone can read it, the panel included.</div>

<h3>Decision for the owner: how to show the re-demo {OPEN}</h3>
<div class="tw"><table>
<tr><th>Option</th><th>What the panel sees</th><th>Risk</th></tr>
<tr><td><b>A. Live site only</b>, nothing pushed</td><td>Everything marked LIVE. The learner window still shows the old words ("Instructional level" with "Started at Proficient, now Developing"). The new word and the practice pages are not visible.</td><td>Lowest. But the panel's own comments about the word would not be seen as done.</td></tr>
<tr><td><b>B. Live site, plus the new screens from this computer</b></td><td>The live site for everything marked LIVE, and a second window from this computer for Emerging, Practice words and a teacher\'s own photo, clearly said to be "after your comments, not yet live".</td><td>Low. Needs the local server and demo data ready, and a good internet connection for the live site.</td></tr>
<tr><td><b>C. Push before the re-demo</b></td><td>Everything on the live site.</td><td>Higher: the TiDB migration risk above, and little time to put things back.</td></tr>
</table></div>
<p><b>Our recommendation: option B</b>, because it shows the panel their comments were acted on without risking the live site the night before.</p>
""", lead='This is a plan to discuss, not an action. Nothing is done until the owner says so.', toc='Commit and merge plan'))

# ------------------------------------------------------------------------------------------------------ Lists
parts.append(sec('lists', 'The three lists', f"""
<div class="three">
<div class="card"><h4>Fixed or built today</h4><ul>
<li>"Frustration" is "Emerging" across the website teacher screens, the public page and the phone code. Phil-IRI numbers unchanged and tested.</li>
<li>The "Reading level over time" line follows the same words and rule as the chip (test added, it failed first).</li>
<li>Practice material and the topic list are in the database, with a teacher page, an Admin page, the phone API and tests.</li>
<li>The study kit's Frustration basis is corrected.</li>
<li>The ERD is redrawn: 36 tables, 53 keys.</li>
<li>A teacher\'s own photo on a story, on the website and in the phone code (not live).</li>
<li>One level rule for the chip, the alert, the message and the line over time (not live).</li>
<li>The app\'s own school year estimate is now called an estimate (not live).</li>
<li>On a small laptop screen the microphone stays in view on a story with a picture (not live).</li>
<li>Phone build 0.7.2 made and checked, not sent.</li>
<li>This guide.</li></ul></div>
<div class="card"><h4>Still open</h4><ul>
<li>A reading expert must choose the practice topics.</li>
<li>The class mix rule still names a level by the step alone.</li>
<li>No Admin screen to see or remove a teacher\'s own picture.</li>
<li>The Terms of Use still names the old word (legal wording, the owner's call).</li>
<li>No phone Teacher screen for practice words. Phone build 0.7.2 carries the phone code but has not been sent or installed; its new picture features need the server push.</li>
<li>How to show the re-demo, and the word to push and merge, are the owner's.</li>
<li>A teacher's reading of the word lists and stories; the Filipino and Cebuano wording by native speakers.</li></ul></div>
<div class="card"><h4>Only a real test shows</h4><ul>
<li>Whether a real child's voice is scored fairly. The "not sure" line, the 90 and 70 lines and the minimum words were set with computer voices.</li>
<li>Whether the check takes a sensible time for a 6 year old.</li>
<li>Whether the phone app behaves on a real phone (nothing here was tried on one).</li>
<li>Whether the two TiDB migrations run cleanly on the live database.</li>
<li>Whether teachers find the plan window, the two dates and the word Emerging clear.</li>
<li>Whether the PHP 149, 299 and 499 samples make sense to a teacher.</li></ul></div>
</div>
""", toc='The three lists'))

# ------------------------------------------------------------------------------------------------------ assemble
toc_links = ''.join(f'<a href="#{i}" class="{"sub" if s else ""}">{t}</a>' for i, t, s in SECTIONS)
html = f"""<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>TaraBasa AI Changes Study Guide</title>
<meta name="claude:search" content="A step by step study guide to changes in a reading app, with screenshots, plain explanations, table diagrams, common questions and short answers. A long scrolling page with a section list.">
<style>{CSS}</style></head>
<body>
<div class="page">
<nav class="toc" aria-label="Sections"><b>On this page</b>{toc_links}</nav>
<main>
<header class="top"><h1>TaraBasa AI: what changed, and why, step by step</h1>
<p>A study guide for the re-demo. Screens, steps, the reason behind each rule, and the table diagrams beside them. Updated 16 December 2026.</p>
<p>{NEW} = new since the first defense &nbsp; {LIVE} = on the live site &nbsp; {LOCAL} = this computer only &nbsp; {IDEA} = a proposal</p></header>
{''.join(parts)}
<footer>Generated by docs/defense/changes-guide/build_guide.py. Screens marked live are the owner's own screenshots of the live site, cropped to the window. Screens marked local are from the app on this computer with made-up demo accounts. No real child appears anywhere. No emoji, no dashes used as punctuation, by the project's copy rules.</footer>
</main></div></body></html>"""

out = os.path.join(HERE, 'TaraBasa-Changes-Study-Guide.html')
with open(out, 'w', encoding='utf-8') as f:
    f.write(html)
print('written', out, round(len(html) / 1024), 'KB')
