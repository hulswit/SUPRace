#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Emulátor dekodéru RACE RESULT – SUP závody (od verze 2.9.82). Slouží k vyzkoušení čipové časomíry bez dekodéru.

Okno s tlačítky startovních čísel: klepnutí = průjezd teď. Emulátor se navenek chová jako dekodér RACE RESULT
(TCP port 3601, stejné příkazy), takže se k němu připojí most čipové časomíry:

    py most-cipy.py --server https://suprace.tomh.cz --zavod <zkratka> --dekoder 127.0.0.1

Instalace (jednou):  py -m pip install PySide6
Spuštění:            py emulator-dekoderu.py   (nebo dvojklik)

Čip u tlačítka: buď „předpona + číslo“ (v administraci pak zapněte „Čip nese startovní číslo“, nebo čipy spárujte stejně),
nebo „Načíst párování…“ – soubor s řádky „číslo;čip[;sada]“ (stejný jako pro Hromadně vložit v administraci).
"""
import re
import socket
import sys
import threading
import time
from datetime import datetime

try:
    from PySide6.QtCore import QSettings, Qt, QTimer
    from PySide6.QtGui import QFont, QKeySequence, QShortcut
    from PySide6.QtWidgets import (QApplication, QCheckBox, QFileDialog, QGridLayout, QGroupBox, QHBoxLayout, QLabel, QLineEdit,
                                   QListWidget, QMainWindow, QMessageBox, QPushButton, QScrollArea, QSpinBox, QSplitter, QVBoxLayout, QWidget)
except ImportError:
    print('Chybí knihovna PySide6. Nainstalujte ji příkazem:  py -m pip install PySide6   (na Macu a v Linuxu: python3 -m pip install PySide6)')
    if len(sys.argv) == 1:
        input('Enter = zavřít okno')
    sys.exit(2)

VER = '1.0'


# ---------------------------------------------------------------- dekodér (TCP, protokol RACE RESULT)

class Decoder:
    """Průjezdy a TCP server: GETPROTOCOL, SETPROTOCOL, PASSINGS, od:počet, GETTIME, PING, SETPUSHPASSINGS (push)."""

    def __init__(self):
        self.lock = threading.Lock()
        self.passings = []      # záznamy průjezdů (řádky protokolu)
        self.file_no = 1
        self.clients = {}       # soket → [adresa, push]
        self.srv = None
        self.port = 0
        self.error = ''
        self.zero_date = False

    def start(self, port):
        self.stop()
        try:
            s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            s.bind(('0.0.0.0', port))
            s.listen(5)
        except OSError as e:
            self.error = 'Port %d nejde otevřít: %s' % (port, e)
            return False
        self.srv, self.port, self.error = s, port, ''
        threading.Thread(target=self._accept, args=(s,), daemon=True).start()
        return True

    def stop(self):
        if self.srv:
            try:
                self.srv.close()
            except OSError:
                pass
            self.srv = None
        with self.lock:
            for c in list(self.clients):
                try:
                    c.close()
                except OSError:
                    pass
            self.clients.clear()

    def _accept(self, srv):
        while True:
            try:
                c, addr = srv.accept()
            except OSError:
                return
            with self.lock:
                self.clients[c] = [addr[0], False]
            threading.Thread(target=self._client, args=(c,), daemon=True).start()

    def _send(self, c, lines):
        c.sendall(''.join(x + '\r\n' for x in lines).encode('ascii', 'replace'))

    def _client(self, c):
        buf = b''
        try:
            while True:
                d = c.recv(4096)
                if not d:
                    break
                buf += d
                while b'\n' in buf:
                    ln, buf = buf.split(b'\n', 1)
                    cmd = ln.decode('ascii', 'replace').strip()
                    if cmd:
                        self._send(c, self._answer(c, cmd))
        except OSError:
            pass
        finally:
            with self.lock:
                self.clients.pop(c, None)
            try:
                c.close()
            except OSError:
                pass

    def _now(self):
        t = time.time()
        d = '0000-00-00' if self.zero_date else time.strftime('%Y-%m-%d', time.localtime(t))
        return d, time.strftime('%H:%M:%S', time.localtime(t)) + '.%03d' % int((t % 1) * 1000)

    def _answer(self, c, cmd):
        with self.lock:
            n = len(self.passings)
            if cmd == 'GETPROTOCOL':
                return ['GETPROTOCOL;2.0;1.0;2.0']
            if cmd.startswith('SETPROTOCOL'):
                return ['SETPROTOCOL;2.0']
            if cmd == 'PASSINGS':
                return ['PASSINGS;%d;%d' % (n, self.file_no)]
            if cmd == 'GETTIME':
                d, t = self._now()
                return ['GETTIME;%s;%s' % (d, t)]
            if cmd == 'PING':
                return ['PING;PONG']
            if cmd.startswith('SETPUSHPASSINGS'):
                p = cmd.split(';')
                on = len(p) > 1 and p[1] == '1'
                self.clients[c][1] = on
                out = ['SETPUSHPASSINGS;%d;0' % on]
                if on and len(p) > 2 and p[2].isdigit():   # push od průjezdu N
                    out += ['#P;' + x for x in self.passings[max(0, int(p[2]) - 1):]]
                return out
            m = re.match(r'^(\d+)(?::(\d+))?$', cmd)
            if m:
                a, b = int(m.group(1)), int(m.group(2) or 1)
                if a < 1 or a > n:
                    return ['ONLY %d' % n, '']
                return self.passings[a - 1:a - 1 + b] + ['']
            return ['ERROR']

    def passing(self, chip, loop):
        d, t = self._now()
        with self.lock:
            no = len(self.passings) + 1
            rec = '%d;%s;%s;%s;1;5;-58;[00];0;1;%d;0;0' % (no, chip, d, t, loop)
            self.passings.append(rec)
            for c, (_, push) in list(self.clients.items()):
                if push:
                    try:
                        self._send(c, ['#P;' + rec])
                    except OSError:
                        pass
        return no, t

    def new_file(self):
        with self.lock:
            self.passings = []
            self.file_no += 1

    def status(self):
        with self.lock:
            return len(self.passings), [a for a, _ in self.clients.values()]


# ---------------------------------------------------------------- okno

class Window(QMainWindow):
    def __init__(self):
        super().__init__()
        self.setWindowTitle('Emulátor dekodéru RACE RESULT – SUP závody')
        self.dec = Decoder()
        self.cfg = QSettings('SUP zavody', 'Emulator dekoderu')
        self.pairs = []          # [(číslo, čip, sada)] z načteného souboru
        self.pairs_name = ''
        self.counts = {}         # klíč tlačítka → počet průjezdů
        self.buttons = {}

        root = QWidget()
        lay = QVBoxLayout(root)
        self.setCentralWidget(root)

        # dekodér
        g = QGroupBox('Dekodér')
        h = QHBoxLayout(g)
        h.addWidget(QLabel('Port'))
        self.port = QSpinBox()
        self.port.setRange(1, 65535)
        self.port.setValue(int(self.cfg.value('port', 3601)))
        h.addWidget(self.port)
        self.run_btn = QPushButton('Spustit')
        self.run_btn.clicked.connect(self.toggle)
        h.addWidget(self.run_btn)
        self.state = QLabel()
        self.state.setTextInteractionFlags(Qt.TextSelectableByMouse)
        h.addWidget(self.state, 1)
        h.addWidget(QLabel('Smyčka'))
        self.loop = QSpinBox()
        self.loop.setRange(0, 99)
        self.loop.setValue(int(self.cfg.value('loop', 1)))
        self.loop.setToolTip('LoopID v záznamu průjezdu (sloupec 11) – pro nastavení „Jen místa / smyčky“')
        h.addWidget(self.loop)
        self.zero = QCheckBox('Datum 0000-00-00')
        self.zero.setToolTip('Dekodér bez nastaveného data posílá 0000-00-00 – aplikace pak použije den závodu')
        self.zero.setChecked(self.cfg.value('zero', 'false') == 'true')
        self.zero.toggled.connect(lambda v: setattr(self.dec, 'zero_date', v))
        self.dec.zero_date = self.zero.isChecked()
        h.addWidget(self.zero)
        lay.addWidget(g)

        # čísla a čipy
        g = QGroupBox('Startovní čísla a čipy')
        h = QHBoxLayout(g)
        h.addWidget(QLabel('Čísla od'))
        self.n_from = QSpinBox()
        self.n_from.setRange(0, 9999)
        self.n_from.setValue(int(self.cfg.value('from', 1)))
        h.addWidget(self.n_from)
        h.addWidget(QLabel('do'))
        self.n_to = QSpinBox()
        self.n_to.setRange(0, 9999)
        self.n_to.setValue(int(self.cfg.value('to', 50)))
        h.addWidget(self.n_to)
        h.addWidget(QLabel('Čip = předpona + číslo'))
        self.prefix = QLineEdit(str(self.cfg.value('prefix', '')))
        self.prefix.setPlaceholderText('např. A → A12')
        self.prefix.setMaximumWidth(120)
        h.addWidget(self.prefix)
        load = QPushButton('Načíst párování…')
        load.setToolTip('Soubor s řádky „číslo;čip[;sada]“ – tlačítka pak pošlou skutečné čipy závodníků')
        load.clicked.connect(self.load_pairs)
        h.addWidget(load)
        self.unload = QPushButton('Zrušit párování')
        self.unload.clicked.connect(self.clear_pairs)
        h.addWidget(self.unload)
        h.addStretch(1)
        for w in (self.n_from, self.n_to):
            w.valueChanged.connect(self.build)
        self.prefix.textChanged.connect(self.build)
        lay.addWidget(g)

        split = QSplitter()
        lay.addWidget(split, 1)

        # tlačítka
        left = QWidget()
        lv = QVBoxLayout(left)
        lv.setContentsMargins(0, 0, 0, 0)
        quick = QHBoxLayout()
        quick.addWidget(QLabel('Číslo nebo čip + Enter'))
        self.quick = QLineEdit()
        self.quick.setPlaceholderText('12 = číslo 12 · cokoli jiného = čip, např. NEZNAMY1')
        self.quick.returnPressed.connect(self.quick_passing)
        quick.addWidget(self.quick, 1)
        lv.addLayout(quick)
        self.info = QLabel()
        self.info.setWordWrap(True)
        lv.addWidget(self.info)
        self.scroll = QScrollArea()
        self.scroll.setWidgetResizable(True)
        lv.addWidget(self.scroll, 1)
        split.addWidget(left)

        # průjezdy
        right = QWidget()
        rv = QVBoxLayout(right)
        rv.setContentsMargins(0, 0, 0, 0)
        rv.addWidget(QLabel('Průjezdy (nejnovější nahoře)'))
        self.list = QListWidget()
        self.list.setFont(QFont('Consolas', 9))
        rv.addWidget(self.list, 1)
        newf = QPushButton('Nový soubor průjezdů (smazat)')
        newf.setToolTip('Jako nový soubor v dekodéru – most pak čte od začátku')
        newf.clicked.connect(self.new_file)
        rv.addWidget(newf)
        split.addWidget(right)
        split.setSizes([700, 380])

        self.hint = QLabel()
        self.hint.setTextInteractionFlags(Qt.TextSelectableByMouse)
        self.hint.setWordWrap(True)
        lay.addWidget(self.hint)

        QShortcut(QKeySequence('Ctrl+L'), self, activated=self.quick.setFocus)
        self.timer = QTimer(self)
        self.timer.timeout.connect(self.refresh)
        self.timer.start(500)
        self.build()
        self.toggle()
        self.resize(1100, 720)

    # ---- dekodér
    def toggle(self):
        if self.dec.srv:
            self.dec.stop()
        elif not self.dec.start(self.port.value()):
            QMessageBox.warning(self, 'Emulátor dekodéru', self.dec.error + '\n\nBěží jiný dekodér nebo emulátor? Zvolte jiný port.')
        self.refresh()

    def refresh(self):
        n, clients = self.dec.status()
        on = bool(self.dec.srv)
        self.run_btn.setText('Zastavit' if on else 'Spustit')
        self.port.setEnabled(not on)
        if on:
            who = ', '.join(clients) if clients else 'zatím nikdo'
            self.state.setText('<b style="color:#1a7f37">● běží</b> na portu %d · připojeno: %s · soubor %d · průjezdů %d' % (self.dec.port, who, self.dec.file_no, n))
        else:
            self.state.setText('<b style="color:#b42318">● zastaveno</b>' + (' – ' + self.dec.error if self.dec.error else ''))
        port = '' if self.port.value() == 3601 else ':%d' % self.port.value()
        self.hint.setText('Most spusťte v příkazovém řádku:  <code>py most-cipy.py --server &lt;adresa aplikace&gt; --zavod &lt;zkratka&gt; --dekoder 127.0.0.1%s</code>'
                          '  (z jiného počítače v síti místo 127.0.0.1 IP adresa tohoto počítače)' % port)

    # ---- tlačítka
    def entries(self):
        if self.pairs:
            return [('%s|%s' % (b, c), b, c, s) for b, c, s in self.pairs]
        a, b = self.n_from.value(), self.n_to.value()
        if b < a:
            a, b = b, a
        b = min(b, a + 999)
        p = self.prefix.text().strip().upper()
        return [(str(n), n, p + str(n), '') for n in range(a, b + 1)]

    def build(self):
        w = QWidget()
        grid = QGridLayout(w)
        grid.setSpacing(6)
        self.buttons = {}
        ents = self.entries()
        cols = 10
        for i, (key, bib, chip, sada) in enumerate(ents):
            btn = QPushButton()
            btn.setMinimumSize(78, 58)
            btn.setToolTip('Průjezd čipu %s' % chip)
            btn.clicked.connect(lambda _=False, k=key, b=bib, c=chip, s=sada: self.passing(c, b, s, k))
            self.buttons[key] = (btn, bib, chip, sada)
            self.paint(key)
            grid.addWidget(btn, i // cols, i % cols)
        grid.setRowStretch(len(ents) // cols + 1, 1)
        self.scroll.setWidget(w)
        self.n_from.setEnabled(not self.pairs)
        self.n_to.setEnabled(not self.pairs)
        self.prefix.setEnabled(not self.pairs)
        self.unload.setVisible(bool(self.pairs))
        if self.pairs:
            self.info.setText('Párování ze souboru %s: %d čipů. Tlačítka posílají čipy závodníků.' % (self.pairs_name, len(self.pairs)))
        else:
            self.info.setText('Tlačítko pošle čip „%s“ + číslo. V administraci zapněte <b>Čip nese startovní číslo</b> (Nastavení → Čipová časomíra), '
                              'nebo závodníkům přidělte čipy stejně – případně načtěte párování ze souboru.' % (self.prefix.text().strip().upper() or ''))
        self.cfg.setValue('from', self.n_from.value())
        self.cfg.setValue('to', self.n_to.value())
        self.cfg.setValue('prefix', self.prefix.text())

    def paint(self, key):
        btn, bib, chip, sada = self.buttons[key]
        n = self.counts.get(key, 0)
        sub = (sada + ' · ' if sada else '') + (chip if self.pairs or self.prefix.text().strip() else '')
        btn.setText('%s%s%s' % (bib, '\n' + sub if sub else '', '\n✓ %d×' % n if n else ''))
        btn.setStyleSheet('QPushButton { font-size: 15px; font-weight: 600; %s }' % ('background: #d3f5dc; border: 1px solid #1a7f37; border-radius: 6px;' if n else ''))

    def passing(self, chip, bib=None, sada='', key=None):
        chip = re.sub(r'\s+', '', chip).upper()
        if not chip or len(chip) > 32 or ';' in chip:
            return
        no, t = self.dec.passing(chip, self.loop.value())
        who = (' · č. %s%s' % (bib, ' ' + sada if sada else '')) if bib is not None else ''
        self.list.insertItem(0, '%5d  %s  čip %-10s%s' % (no, t, chip, who))
        if key is not None:
            self.counts[key] = self.counts.get(key, 0) + 1
            self.paint(key)
        self.refresh()

    def quick_passing(self):
        v = self.quick.text().strip()
        self.quick.clear()
        if not v:
            return
        if v.isdigit():
            hits = [k for k, (_, b, _, _) in self.buttons.items() if str(b) == str(int(v))]
            if len(hits) == 1:
                _, b, c, s = self.buttons[hits[0]]
                self.passing(c, b, s, hits[0])
                return
            if len(hits) > 1:
                QMessageBox.information(self, 'Emulátor dekodéru', 'Číslo %s je ve víc sadách – klepněte na správné tlačítko.' % v)
                return
            if not self.pairs:
                self.passing(self.prefix.text().strip() + str(int(v)), int(v))
                return
        self.passing(v)

    def new_file(self):
        if QMessageBox.question(self, 'Emulátor dekodéru', 'Smazat průjezdy a začít nový soubor průjezdů?') != QMessageBox.Yes:
            return
        self.dec.new_file()
        self.counts = {}
        self.list.clear()
        for k in self.buttons:
            self.paint(k)
        self.refresh()

    # ---- párování
    def load_pairs(self):
        path, _ = QFileDialog.getOpenFileName(self, 'Párování čísel a čipů', '', 'Text a CSV (*.txt *.csv);;Všechny soubory (*)')
        if not path:
            return
        try:
            with open(path, 'rb') as f:
                raw = f.read()
            try:
                text = raw.decode('utf-8-sig')
            except UnicodeDecodeError:
                text = raw.decode('cp1250', 'replace')
        except OSError as e:
            QMessageBox.warning(self, 'Emulátor dekodéru', 'Soubor nejde přečíst: %s' % e)
            return
        pairs = []
        for ln in text.splitlines():
            f = [x.strip() for x in re.split(r'[;\t,]', ln)]
            if len(f) < 2 or not f[0].isdigit() or not f[1]:
                continue
            pairs.append((int(f[0]), re.sub(r'\s+', '', f[1]).upper(), f[2] if len(f) > 2 else ''))
        if not pairs:
            QMessageBox.warning(self, 'Emulátor dekodéru', 'V souboru nejsou řádky „číslo;čip[;sada]“.')
            return
        pairs.sort(key=lambda x: (x[2], x[0]))
        self.pairs, self.pairs_name, self.counts = pairs, path.replace('\\', '/').split('/')[-1], {}
        self.build()

    def clear_pairs(self):
        self.pairs, self.counts = [], {}
        self.build()

    def closeEvent(self, e):
        self.cfg.setValue('port', self.port.value())
        self.cfg.setValue('loop', self.loop.value())
        self.cfg.setValue('zero', 'true' if self.zero.isChecked() else 'false')
        self.dec.stop()
        super().closeEvent(e)


def main():
    app = QApplication(sys.argv)
    app.setApplicationName('Emulátor dekodéru')
    w = Window()
    w.show()
    return app.exec()


if __name__ == '__main__':
    sys.exit(main())
