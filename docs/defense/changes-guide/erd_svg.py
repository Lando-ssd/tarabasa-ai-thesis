"""
Small helper that draws crow's foot ER diagrams as inline SVG for the changes guide.

Notation (read the marker at the END of a line, next to a box):
  the marker says how many of THAT box's rows go with ONE row of the box at the other end of the line.
    two bars        exactly one
    bar and circle  zero or one
    foot and bar    one or many
    foot and circle zero or many
Only the tables and columns that matter for the screen are drawn. The real list is in docs/database-reference/erd.
"""

W = 210
HEAD = 28
ROW = 18


def esc(s):
    return str(s).replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')


def box_h(rows):
    return HEAD + ROW * len(rows) + 8


class Diagram:
    def __init__(self, width, height, label):
        self.w = width
        self.h = height
        self.label = label
        self.ents = {}
        self.parts = []

    def entity(self, name, x, y, rows, note=None):
        h = box_h(rows)
        self.ents[name] = (x, y, W, h)
        s = ['<g class="ent">']
        s.append(f'<rect class="body" x="{x}" y="{y}" width="{W}" height="{h}" rx="7"/>')
        s.append(f'<path class="hd" d="M{x} {y + HEAD} V{y + 7} Q{x} {y} {x + 7} {y} H{x + W - 7} Q{x + W} {y} {x + W} {y + 7} V{y + HEAD} Z"/>')
        s.append(f'<text class="tt" x="{x + 10}" y="{y + 19}">{esc(name)}</text>')
        for i, (tag, col) in enumerate(rows):
            yy = y + HEAD + ROW * i + 14
            cls = {'PK': 'tg pk', 'FK': 'tg fk', 'UQ': 'tg uq'}.get(tag, 'tg')
            s.append(f'<text class="{cls}" x="{x + 9}" y="{yy}">{esc(tag)}</text>')
            s.append(f'<text class="cl" x="{x + 40}" y="{yy}">{esc(col)}</text>')
        if note:
            s.append(f'<text class="nt" x="{x + 10}" y="{y + h + 14}">{esc(note)}</text>')
        s.append('</g>')
        self.parts.append(''.join(s))

    def _anchor(self, spec):
        name, side, pos = spec
        x, y, w, h = self.ents[name]
        if side == 'R':
            return (x + w, y + pos), (1, 0)
        if side == 'L':
            return (x, y + pos), (-1, 0)
        if side == 'T':
            return (x + pos, y), (0, -1)
        return (x + pos, y + h), (0, 1)

    @staticmethod
    def _marker(x, y, dx, dy, kind):
        px, py = -dy, dx
        out = []

        def P(a, b):
            return (x + dx * a + px * b, y + dy * a + py * b)

        def line(p, q):
            out.append(f'<line x1="{p[0]:.1f}" y1="{p[1]:.1f}" x2="{q[0]:.1f}" y2="{q[1]:.1f}"/>')

        def bar(a):
            line(P(a, -7), P(a, 7))

        def circ(a):
            c = P(a, 0)
            out.append(f'<circle class="o" cx="{c[0]:.1f}" cy="{c[1]:.1f}" r="5"/>')

        def foot():
            tip = P(15, 0)
            for b in (-8, 0, 8):
                line(tip, P(0, b))

        if kind == '1':
            bar(11)
            bar(17)
        elif kind == '01':
            bar(11)
            circ(21)
        elif kind == '1N':
            foot()
            bar(21)
        elif kind == '0N':
            foot()
            circ(26)
        return ''.join(out)

    def link(self, a, b, ka, kb, label=None, via=(), lab=None, dashed=False):
        pa, da = self._anchor(a)
        pb, db = self._anchor(b)
        pts = [pa] + list(via) + [pb]
        cls = 'rel dashed' if dashed else 'rel'
        s = [f'<g class="{cls}">']
        s.append('<polyline points="' + ' '.join(f'{p[0]},{p[1]}' for p in pts) + '"/>')
        if not dashed:
            s.append(self._marker(pa[0], pa[1], da[0], da[1], ka))
            s.append(self._marker(pb[0], pb[1], db[0], db[1], kb))
        s.append('</g>')
        if label:
            if lab is None:
                lab = ((pts[0][0] + pts[1][0]) / 2, (pts[0][1] + pts[1][1]) / 2 - 8)
            s.append(f'<text class="lb" x="{lab[0]}" y="{lab[1]}" text-anchor="middle">{esc(label)}</text>')
        self.parts.append(''.join(s))

    def text(self, x, y, s, cls='nt', anchor='start'):
        self.parts.append(f'<text class="{cls}" x="{x}" y="{y}" text-anchor="{anchor}">{esc(s)}</text>')

    def svg(self):
        return (f'<svg class="erd" viewBox="0 0 {self.w} {self.h}" role="img" aria-label="{esc(self.label)}" xmlns="http://www.w3.org/2000/svg">'
                + ''.join(self.parts) + '</svg>')


def legend():
    d = Diagram(760, 96, 'How to read the end of a line')
    items = [('1', 'exactly one'), ('01', 'zero or one'), ('1N', 'one or many'), ('0N', 'zero or many')]
    for i, (k, t) in enumerate(items):
        x = 20 + i * 185
        # a short horizontal line with the marker at its right end pointing left
        d.parts.append(f'<g class="rel"><polyline points="{x},40 {x + 110},40"/>{Diagram._marker(x + 110, 40, -1, 0, k)}</g>')
        d.parts.append(f'<text class="lb" x="{x + 55}" y="72" text-anchor="middle">{esc(t)}</text>')
    return d.svg()


# ------------------------------------------------------------------------------------------------ diagrams used in the guide

def d_primer_11():
    d = Diagram(560, 150, 'One to one: users and teachers')
    d.entity('users', 0, 10, [('PK', 'id'), ('UQ', 'email'), ('', 'user_type')])
    d.entity('teachers', 330, 10, [('PK', 'id'), ('FK', 'user_id  (unique)'), ('', 'plan')])
    d.link(('users', 'R', 55), ('teachers', 'L', 55), '1', '01', 'is the sign in of', lab=(270, 47))
    return d.svg()


def d_primer_1n():
    d = Diagram(560, 175, 'One to many: a teacher and school years')
    d.entity('teachers', 0, 10, [('PK', 'id'), ('FK', 'user_id'), ('', 'plan')])
    d.entity('school_years', 330, 10, [('PK', 'id'), ('FK', 'teacher_id'), ('', 'label'), ('', 'starts_on'), ('', 'ends_on')])
    d.link(('teachers', 'R', 55), ('school_years', 'L', 55), '1', '0N', 'has', lab=(270, 47))
    return d.svg()


def d_primer_mn():
    d = Diagram(870, 170, 'Many to many: parents and learners through a bridge table')
    d.entity('parents', 0, 10, [('PK', 'id'), ('FK', 'user_id'), ('', 'ui_language')])
    d.entity('parent_learners', 330, 10, [('PK', 'id'), ('FK', 'parent_id'), ('FK', 'learner_id'), ('', 'relationship'), ('UQ', 'parent_id + learner_id')])
    d.entity('learners', 660, 10, [('PK', 'id'), ('UQ', 'learner_code'), ('', 'first_name')])
    d.link(('parents', 'R', 55), ('parent_learners', 'L', 55), '1', '0N', 'has', lab=(270, 47))
    d.link(('parent_learners', 'R', 55), ('learners', 'L', 55), '0N', '1', 'is for', lab=(600, 47))
    return d.svg()


def d_plan():
    d = Diagram(840, 360, 'Plan: users, teachers, plan_payments, classes, learners')
    d.entity('users', 0, 10, [('PK', 'id'), ('UQ', 'email'), ('', 'user_type')])
    d.entity('teachers', 320, 10, [('PK', 'id'), ('FK', 'user_id'), ('', 'plan'), ('', 'plan_ends_at'), ('', 'license_status')])
    d.entity('plan_payments', 630, 10, [('PK', 'id'), ('FK', 'teacher_id'), ('', 'plan'), ('', 'amount'), ('', 'method'), ('UQ', 'reference'), ('', 'period_end')])
    d.entity('classes', 320, 210, [('PK', 'id'), ('FK', 'teacher_id'), ('', 'section'), ('', 'grade_level')])
    d.entity('learners', 630, 210, [('PK', 'id'), ('FK', 'class_id  (may be empty)'), ('UQ', 'learner_code')])
    d.link(('users', 'R', 55), ('teachers', 'L', 55), '1', '01', lab=(265, 47))
    d.link(('teachers', 'R', 55), ('plan_payments', 'L', 55), '1', '0N', 'pays', lab=(575, 47))
    d.link(('teachers', 'B', 105), ('classes', 'T', 105), '1', '0N', 'opens', lab=(452, 175))
    d.link(('classes', 'R', 65), ('learners', 'L', 65), '01', '0N', 'holds', lab=(575, 267))
    d.text(0, 330, 'Seats used = learners in the teacher\'s classes of the current school year. Counted, not stored.', 'nt')
    return d.svg()


def d_school_year():
    d = Diagram(700, 380, 'School year: teachers, school_years, classes')
    d.entity('teachers', 0, 10, [('PK', 'id'), ('FK', 'user_id'), ('', 'plan')])
    d.entity('school_years', 400, 10, [('PK', 'id'), ('FK', 'teacher_id'), ('', 'label  (2026-2027)'), ('', 'starts_on'), ('', 'ends_on'), ('UQ', 'teacher_id + label')])
    d.entity('classes', 0, 200, [('PK', 'id'), ('FK', 'teacher_id'), ('', 'section'), ('', 'grade_level'), ('', 'school_year  (the label)')])
    d.link(('teachers', 'R', 55), ('school_years', 'L', 55), '1', '0N', 'types', lab=(305, 47))
    d.link(('teachers', 'B', 105), ('classes', 'T', 105), '1', '0N', 'opens', lab=(66, 160))
    d.link(('classes', 'R', 100), ('school_years', 'B', 105), '', '', via=[(505, 300)], dashed=True)
    d.text(250, 326, 'dashed: matched by the label text', 'nt')
    d.text(250, 342, '(teacher + label), not a foreign key', 'nt')
    return d.svg()


def d_learner():
    d = Diagram(840, 520, 'Learner window: classes, learners, readings, checks, words, parents')
    d.entity('classes', 0, 10, [('PK', 'id'), ('', 'section'), ('', 'grade_level')])
    d.entity('learners', 315, 10, [('PK', 'id'), ('FK', 'class_id  (may be empty)'), ('UQ', 'learner_code'), ('', 'reading_rung'), ('', 'reading_band')])
    d.entity('reading_sessions', 630, 10, [('PK', 'id'), ('FK', 'learner_id'), ('', 'accuracy_percent'), ('', 'rung_before'), ('', 'rung_after'), ('', 'timestamp')])
    d.entity('personal_word_bank', 315, 215, [('PK', 'id'), ('FK', 'learner_id'), ('', 'word'), ('', 'practised_on'), ('', 'removed_at'), ('UQ', 'learner_id + word')])
    d.entity('reading_checks', 630, 215, [('PK', 'id'), ('FK', 'learner_id'), ('', 'band'), ('', 'start_rung'), ('', 'finished_at')])
    d.entity('parent_learners', 0, 215, [('PK', 'id'), ('FK', 'parent_id'), ('FK', 'learner_id'), ('UQ', 'parent_id + learner_id')])
    d.entity('parents', 0, 390, [('PK', 'id'), ('FK', 'user_id'), ('', 'ui_language')])
    d.link(('classes', 'R', 50), ('learners', 'L', 50), '01', '0N', 'holds', lab=(262, 42))
    d.link(('learners', 'R', 50), ('reading_sessions', 'L', 50), '1', '0N', 'reads', lab=(577, 42))
    d.link(('learners', 'B', 120), ('personal_word_bank', 'T', 120), '1', '0N', 'misses', lab=(405, 190))
    d.link(('learners', 'R', 115), ('reading_checks', 'L', 115), '1', '0N', 'is checked', via=[(572, 125), (572, 330)], lab=(572, 108))
    d.link(('learners', 'L', 100), ('parent_learners', 'R', 55), '1', '0N', 'is linked', via=[(262, 110), (262, 270)], lab=(222, 160))
    d.link(('parent_learners', 'B', 105), ('parents', 'T', 105), '0N', '1', 'is linked', lab=(150, 357))
    return d.svg()


def d_alerts():
    d = Diagram(840, 420, 'Notices: users, notifications, learners, teacher_alert_actions')
    d.entity('users', 0, 10, [('PK', 'id'), ('UQ', 'email'), ('', 'user_type')])
    d.entity('notifications', 315, 10, [('PK', 'id'), ('FK', 'recipient_user_id'), ('FK', 'learner_id'), ('', 'type'), ('', 'message'), ('', 'is_read')])
    d.entity('learners', 630, 10, [('PK', 'id'), ('UQ', 'learner_code'), ('', 'first_name')])
    d.entity('teachers', 0, 240, [('PK', 'id'), ('FK', 'user_id'), ('', 'plan')])
    d.entity('teacher_alert_actions', 315, 240, [('PK', 'id'), ('FK', 'teacher_id'), ('FK', 'learner_id'), ('', 'kind'), ('', 'handled_at'), ('UQ', 'teacher + learner + kind')])
    d.link(('users', 'R', 50), ('notifications', 'L', 50), '1', '0N', 'is told', lab=(262, 42))
    d.link(('learners', 'L', 50), ('notifications', 'R', 50), '1', '0N', 'is about', lab=(577, 42))
    d.link(('teachers', 'R', 50), ('teacher_alert_actions', 'L', 50), '1', '0N', 'handles', lab=(262, 272))
    d.link(('learners', 'B', 60), ('teacher_alert_actions', 'R', 60), '1', '0N', 'is handled for', via=[(690, 300)], lab=(610, 292))
    return d.svg()


def d_practice():
    d = Diagram(840, 380, 'Practice material: practice_topics, practice_items, practice_item_hides, teachers')
    d.entity('practice_topics', 0, 10, [('PK', 'id'), ('UQ', 'key  (animals)'), ('', 'name'), ('', 'status  (draft, waiting, confirmed)'), ('', 'chosen_by, chosen_role, chosen_on')])
    d.entity('practice_items', 315, 10, [('PK', 'id'), ('', 'kind  (word, sentence)'), ('', 'text'), ('', 'level'), ('', 'topic_key  (may be empty)'), ('FK', 'teacher_id  (empty = starter)'), ('UQ', 'teacher + kind + text')])
    d.entity('teachers', 630, 10, [('PK', 'id'), ('FK', 'user_id'), ('', 'plan')])
    d.entity('practice_item_hides', 315, 235, [('PK', 'id'), ('FK', 'teacher_id'), ('FK', 'practice_item_id'), ('UQ', 'teacher + item')])
    d.link(('practice_topics', 'R', 45), ('practice_items', 'L', 45), '01', '0N', 'by key', lab=(262, 47), dashed=True)
    d.link(('teachers', 'L', 45), ('practice_items', 'R', 45), '01', '0N', 'adds', lab=(577, 47))
    d.link(('practice_items', 'B', 105), ('practice_item_hides', 'T', 105), '1', '0N', 'is hidden by', lab=(472, 200))
    d.link(('teachers', 'B', 70), ('practice_item_hides', 'R', 60), '1', '0N', 'hides', via=[(700, 295)], lab=(612, 287))
    d.text(0, 205, 'dashed: the topic is matched by its key text,', 'nt')
    d.text(0, 221, 'not a foreign key (by design)', 'nt')
    return d.svg()
