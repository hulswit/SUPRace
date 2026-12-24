#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Most čipové časomíry – SUP závody (od verze 2.9.81).

Běží na notebooku v cíli: čte průjezdy z čipové časomíry a hned je posílá do aplikace (administrace → Nastavení → Čipová časomíra).
Potřebuje jen Python 3.8 nebo novější (python.org), žádné další balíčky.

Zdroje průjezdů:
  --dekoder 192.168.1.10        dekodér RACE RESULT (TCP 3601) – most se ptá na nové průjezdy každou sekundu
  --tcp 10.0.0.5:4000           jiná časomíra, která po síti posílá řádky průjezdů (formát se nastavuje v administraci)
  --soubor C:\\cas\\pruchody.txt  soubor, do kterého časomíra průjezdy průběžně připisuje
  --zkusebni-dekoder            zkušební dekodér na tomto počítači (napíšete čip + Enter = průjezd) – na vyzkoušení celé cesty

Přihlášení: adresa aplikace, závod (zkratka z adresy veřejného webu závodu) a PIN čipové časomíry (administrace → Nastavení → PINy).
PIN se nikam neukládá – zadá se při spuštění. Průjezdy, které se zrovna nepodaří odeslat (výpadek signálu), čekají v souboru
most-cipy-<závod>.fronta vedle tohoto skriptu a odešlou se samy, i po dalším spuštění. Stejný průjezd poslaný dvakrát aplikace přeskočí.

Příklad:  py most-cipy.py --server https://suprace.tomh.cz --zavod letni-sup-2027 --dekoder 192.168.1.10
Spuštění bez parametrů (i dvojklikem) se na vše zeptá.
"""
import argparse
import getpass
import http.cookiejar
import json
import os
import re
import socket
import sys
import threading
import time
import urllib.error
import urllib.request

VER = '1.0'
HERE = os.path.dirname(os.path.abspath(__file__))
STOP = threading.Event()
PRINT = threading.Lock()


def log(msg):
    with PRINT:
        print(time.strftime('%H:%M:%S'), msg, flush=True)


class NetErr(Exception):
    pass


class ApiErr(Exception):
    def __init__(self, code, msg):
        super().__init__(msg or code)
        self.code = code


# ---------------------------------------------------------------- server

class Server:
    def __init__(self, base, slug, pin):
        base = base.strip()
        if not re.match(r'^https?://', base):
            base = 'https://' + base
        base = re.sub(r'(administrace|casomira\.php|index\.php|api\.php).*$', '', base)
        self.api = base.rstrip('/') + '/api.php'
        self.slug, self.pin = slug, pin
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''
        self.race_id = None
        self.race_name = ''

    def call(self, fn, args, timeout=25):
        body = json.dumps({'fn': fn, 'args': args}).encode('utf-8')
        req = urllib.request.Request(self.api, data=body, headers={
            'Content-Type': 'application/json', 'X-SUP': '2', 'X-Lang': 'cs', 'X-CSRF-Token': self.csrf, 'User-Agent': 'most-cipy/' + VER})
        try:
            with self.op.open(req, timeout=timeout) as r:
                data = json.loads(r.read().decode('utf-8'))
        except urllib.error.HTTPError as e:
            try:
                data = json.loads(e.read().decode('utf-8'))
            except Exception:
                raise NetErr('server odpověděl chybou HTTP %d' % e.code)
        except (urllib.error.URLError, socket.timeout, OSError, ValueError) as e:
            raise NetErr(str(getattr(e, 'reason', e)))
        if not data.get('ok'):
            raise ApiErr(data.get('code', ''), data.get('error', ''))
        return data['res']

    def login(self):
        self.csrf = ''
        me = self.call('loginPin', {'slug': self.slug, 'pin': self.pin, 'chip': True})
        self.csrf = me.get('csrf', '')
        self.race_id = (me.get('race') or {}).get('id')
        self.race_name = (me.get('race') or {}).get('name', '')
        if not self.race_id:
            raise ApiErr('AUTH', 'přihlášení se nepovedlo')


# ---------------------------------------------------------------- fronta a stav (soubory vedle skriptu)

class Store:
    def __init__(self, slug):
        safe = re.sub(r'[^A-Za-z0-9_-]', '_', slug) or 'zavod'
        self.qf = os.path.join(HERE, 'most-cipy-%s.fronta' % safe)
        self.sf = os.path.join(HERE, 'most-cipy-%s.stav' % safe)
        self.rf = os.path.join(HERE, 'most-cipy-%s.odmitnute' % safe)
        self.lock = threading.Lock()
        self.items = []
        self.state = {}
        try:
            with open(self.qf, encoding='utf-8') as f:
                self.items = [x.rstrip('\n') for x in f if x.strip()]
        except OSError:
            pass
        try:
            with open(self.sf, encoding='utf-8') as f:
                self.state = json.load(f)
        except (OSError, ValueError):
            self.state = {}

    def _write_queue(self):
        tmp = self.qf + '.tmp'
        with open(tmp, 'w', encoding='utf-8') as f:
            f.write(''.join(x + '\n' for x in self.items))
        os.replace(tmp, self.qf)

    def add(self, lines):
        clean = []
        for ln in lines:
            ln = re.sub(r'[\x00-\x08\x0b-\x1f\x7f]', '', ln).strip()
            if ln and len(ln) <= 480:
                clean.append(ln)
        if not clean:
            return
        with self.lock:
            self.items.extend(clean)
            with open(self.qf, 'a', encoding='utf-8') as f:
                f.write(''.join(x + '\n' for x in clean))

    def peek(self, n):
        with self.lock:
            return self.items[:n]

    def drop(self, n):
        with self.lock:
            del self.items[:n]
            self._write_queue()

    def reject(self, line):
        with open(self.rf, 'a', encoding='utf-8') as f:
            f.write(time.strftime('%Y-%m-%d %H:%M:%S') + '\t' + line + '\n')

    def size(self):
        with self.lock:
            return len(self.items)

    def save_state(self):
        with self.lock:
            tmp = self.sf + '.tmp'
            with open(tmp, 'w', encoding='utf-8') as f:
                json.dump(self.state, f)
            os.replace(tmp, self.sf)


INFO = {'host': '', 'mode': '', 'dec_n': None, 'dec': '', 'dec_t': 0.0, 'err': ''}


# ---------------------------------------------------------------- čtení řádků ze soketu

class LineSock:
    def __init__(self, host, port, timeout=10):
        self.s = socket.create_connection((host, port), timeout=timeout)
        self.s.settimeout(timeout)
        self.buf = b''

    def send(self, cmd):
        self.s.sendall(cmd.encode('ascii', 'replace') + b'\r\n')

    def line(self):
        while b'\n' not in self.buf:
            d = self.s.recv(65536)
            if not d:
                raise ConnectionError('spojení ukončeno')
            self.buf += d
        ln, self.buf = self.buf.split(b'\n', 1)
        return ln.decode('utf-8', 'replace').rstrip('\r')

    def close(self):
        try:
            self.s.close()
        except OSError:
            pass


def hostport(text, default):
    text = text.strip()
    if text.count(':') == 1:
        h, p = text.split(':')
        return h, int(p)
    return text, default


# ---------------------------------------------------------------- zdroje průjezdů

def source_raceresult(store, addr, args):
    """Dekodér RACE RESULT: PASSINGS (počet průjezdů), pak „od:počet“ – záznamy průjezdů a prázdný řádek."""
    host, port = hostport(addr, 3601)
    key = '%s:%d' % (host, port)
    INFO.update(host=key, mode='raceresult')
    rr = store.state.setdefault('rr', {}).setdefault(key, {})
    if args.od is not None:
        rr.update(last=max(0, args.od - 1), file=rr.get('file'))
    while not STOP.is_set():
        sock = None
        try:
            sock = LineSock(host, port)

            def cmd(c):
                sock.send(c)
                head = c.split(';')[0]
                for _ in range(50):
                    ln = sock.line()
                    if ln.startswith(head) or ln.startswith('ERROR'):
                        return ln
                raise ConnectionError('dekodér neodpovídá na ' + head)

            proto = cmd('GETPROTOCOL').split(';')
            if len(proto) >= 4 and proto[3]:
                cmd('SETPROTOCOL;' + proto[3])
            log('Připojeno k dekodéru %s (protokol %s).' % (key, proto[3] if len(proto) >= 4 else '?'))
            INFO['err'] = ''
            last_time = 0.0
            while not STOP.is_set():
                p = cmd('PASSINGS').split(';')
                n = int(p[1]) if len(p) > 1 and p[1].isdigit() else 0
                fileno = p[2] if len(p) > 2 else ''
                if 'last' not in rr or rr.get('file') != fileno or n < rr.get('last', 0):
                    if 'last' in rr and (rr.get('file') != fileno or n < rr.get('last', 0)):
                        log('Dekodér začal nový soubor průjezdů (%s) – čtu od začátku.' % (fileno or '?'))
                    rr['last'] = n if (args.jen_nove and 'last' not in rr) else 0
                    rr['file'] = fileno
                    store.save_state()
                INFO['dec_n'] = n
                while rr['last'] < n and not STOP.is_set():
                    k = min(n - rr['last'], 200)
                    sock.send('%d:%d' % (rr['last'] + 1, k))
                    got, top = [], rr['last']
                    while True:
                        ln = sock.line()
                        if ln.strip() == '' or ln.startswith('ONLY'):
                            break
                        f = ln.split(';')
                        if f[0].strip().isdigit():
                            got.append(ln)
                            top = max(top, int(f[0]))
                    if not got:
                        break
                    store.add(got)
                    for ln in got[-3:]:
                        f = ln.split(';')
                        if len(f) > 3:
                            log('  průjezd %s  čip %s  %s' % (f[0], f[1], f[3]))
                    if len(got) > 3:
                        log('  … a dalších %d průjezdů' % (len(got) - 3))
                    rr['last'] = top
                    store.save_state()
                if time.monotonic() - last_time >= 10:
                    t = cmd('GETTIME')
                    INFO['dec'] = t.split(';', 1)[1] if ';' in t else ''
                    INFO['dec_t'] = time.monotonic()
                    last_time = time.monotonic()
                STOP.wait(args.interval)
        except (OSError, ConnectionError, ValueError) as e:
            INFO['err'] = 'dekodér %s: %s' % (key, e)
            log('Dekodér %s nedostupný (%s) – zkusím znovu za 3 s.' % (key, e))
            STOP.wait(3)
        finally:
            if sock:
                sock.close()


def source_tcp(store, addr, args):
    """Obecná časomíra: po připojení (případně po úvodním příkazu) posílá řádky průjezdů."""
    host, port = hostport(addr, 3601)
    key = '%s:%d' % (host, port)
    INFO.update(host=key, mode='tcp')
    while not STOP.is_set():
        sock = None
        try:
            sock = LineSock(host, port, timeout=30)
            if args.prikaz:
                for c in args.prikaz.split('|'):
                    sock.send(c)
            log('Připojeno k časomíře %s.' % key)
            INFO['err'] = ''
            while not STOP.is_set():
                try:
                    ln = sock.line()
                except socket.timeout:
                    continue
                if ln.strip():
                    store.add([ln])
                    log('  ' + ln[:100])
        except (OSError, ConnectionError) as e:
            INFO['err'] = 'časomíra %s: %s' % (key, e)
            log('Časomíra %s nedostupná (%s) – zkusím znovu za 3 s.' % (key, e))
            STOP.wait(3)
        finally:
            if sock:
                sock.close()


def source_file(store, path, args):
    """Soubor, do kterého časomíra připisuje průjezdy: čtou se nové celé řádky (pozice se pamatuje)."""
    path = os.path.abspath(path)
    INFO.update(host=os.path.basename(path)[:80], mode='soubor')
    st = store.state.setdefault('file', {})
    pos = int(st.get(path, 0))
    rest = b''
    warned = False
    while not STOP.is_set():
        try:
            size = os.path.getsize(path)
            if size < pos:
                log('Soubor se zkrátil – čtu ho od začátku.')
                pos, rest = 0, b''
            if size > pos:
                with open(path, 'rb') as f:
                    f.seek(pos)
                    data = f.read(size - pos)
                pos += len(data)
                data = rest + data
                *lines, rest = data.split(b'\n')
                got = [x.decode('utf-8', 'replace').rstrip('\r') for x in lines if x.strip()]
                store.add(got)
                if got:
                    log('  ze souboru %d nových řádků' % len(got))
                st[path] = pos - len(rest)
                store.save_state()
            INFO['err'] = ''
            warned = False
        except OSError as e:
            INFO['err'] = 'soubor: %s' % e
            if not warned:
                log('Soubor %s zatím nejde číst (%s) – čekám.' % (path, e))
                warned = True
        STOP.wait(args.interval)


# ---------------------------------------------------------------- zkušební dekodér

def test_decoder(args):
    """Napodobí dekodér RACE RESULT na tomto počítači: čip + Enter = průjezd teď (nebo --cipy A,B --kazdych 5 samo)."""
    port = args.port or 3601
    passings = []
    lock = threading.Lock()

    def add(chip):
        now = time.time()
        t = time.strftime('%H:%M:%S', time.localtime(now)) + '.%03d' % int((now % 1) * 1000)
        with lock:
            no = len(passings) + 1
            passings.append('%d;%s;0000-00-00;%s;1;3;-60;[00];0;1;1;0;0' % (no, chip, t))
        log('Průjezd %d: čip %s v %s' % (no, chip, t))

    def client(c):
        ls = LineSock.__new__(LineSock)
        ls.s, ls.buf = c, b''
        c.settimeout(None)
        try:
            while True:
                cmd = ls.line().strip()
                with lock:
                    if cmd == 'GETPROTOCOL':
                        out = ['GETPROTOCOL;2.0;1.0;2.0']
                    elif cmd.startswith('SETPROTOCOL'):
                        out = ['SETPROTOCOL;2.0']
                    elif cmd == 'PASSINGS':
                        out = ['PASSINGS;%d;1' % len(passings)]
                    elif cmd == 'GETTIME':
                        now = time.time()
                        out = ['GETTIME;0000-00-00;' + time.strftime('%H:%M:%S', time.localtime(now)) + '.%03d' % int((now % 1) * 1000)]
                    elif cmd == 'PING':
                        out = ['PING;PONG']
                    elif re.match(r'^\d+(:\d+)?$', cmd):
                        a, _, b = cmd.partition(':')
                        a, b = int(a), int(b or 1)
                        out = ['ONLY %d' % len(passings), ''] if a > len(passings) or a < 1 else passings[a - 1:a - 1 + b] + ['']
                    else:
                        out = ['ERROR']
                c.sendall(''.join(x + '\r\n' for x in out).encode('ascii'))
        except (OSError, ConnectionError):
            pass
        finally:
            c.close()

    srv = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    srv.bind(('127.0.0.1' if not args.sit else '0.0.0.0', port))
    srv.listen(5)
    log('Zkušební dekodér běží na portu %d. Most spusťte v druhém okně s parametrem --dekoder 127.0.0.1:%d.' % (port, port))
    log('Napište číslo čipu a Enter = průjezd teď (víc čipů oddělte mezerou). Ukončení Ctrl+C.')
    def accept():
        while not STOP.is_set():
            c, _ = srv.accept()
            threading.Thread(target=client, args=(c,), daemon=True).start()
    threading.Thread(target=accept, daemon=True).start()
    if args.cipy:
        chips = [x.strip().upper() for x in args.cipy.split(',') if x.strip()]

        def auto():
            i = 0
            while not STOP.wait(args.kazdych):
                add(chips[i % len(chips)])
                i += 1
        threading.Thread(target=auto, daemon=True).start()
    try:
        for ln in sys.stdin:
            for chip in ln.split():
                add(chip.upper())
        while not STOP.wait(1):
            pass
    except KeyboardInterrupt:
        pass


# ---------------------------------------------------------------- odesílání

def sender(srv, store, args):
    last = 0.0
    fails = 0
    single = 0   # po odmítnutí dávky se posílá po jednom řádku
    while not STOP.is_set():
        batch = store.peek(1 if single else 200)
        if not batch and time.monotonic() - last < 10:
            STOP.wait(0.3)
            continue
        info = {'host': INFO['host'][:80], 'mode': INFO['mode'], 'ver': VER, 'queue': max(0, store.size() - len(batch)), 'err': INFO['err'][:200]}
        if INFO['dec_n'] is not None:
            info['dec_n'] = INFO['dec_n']
        if INFO['dec']:
            info['dec'] = INFO['dec'][:40]
            info['age'] = int(min(3600, time.monotonic() - INFO['dec_t']) * 1000)
        try:
            if not srv.race_id:
                srv.login()
                log('Přihlášeno do závodu %s.' % srv.race_name)
            r = srv.call('chipPush', {'race_id': srv.race_id, 'lines': batch, 'src': args.src, 'info': info})
            store.drop(len(batch))
            last = time.monotonic()
            if fails:
                log('Spojení se serverem obnoveno.')
            fails = 0
            single = max(0, single - 1)
            n, a = r['n'], r.get('applied')
            if batch:
                msg = 'Odesláno %d: nové %d' % (len(batch), n['saved'])
                if n['dup']:
                    msg += ', už uložené %d' % n['dup']
                if n['bad']:
                    msg += ', nečitelné %d (zkontrolujte formát v administraci)' % n['bad']
                if n['loc']:
                    msg += ', jiné místo %d' % n['loc']
                if a and a.get('finish'):
                    msg += ' → dojezdy %d' % a['finish']
                log(msg + (' · ve frontě %d' % store.size() if store.size() else ''))
        except ApiErr as e:
            if e.code in ('AUTH', 'CSRF', 'FORBIDDEN') and srv.race_id:
                srv.race_id = None
                continue
            if e.code == 'VALIDATION' and batch and srv.race_id and not single:
                # odmítnutá dávka: když server přijme prázdné hlášení, je chyba v řádcích – posílat po jednom
                try:
                    srv.call('chipPush', {'race_id': srv.race_id, 'lines': [], 'src': args.src, 'info': info})
                    single = 200
                    continue
                except (ApiErr, NetErr):
                    pass
            elif e.code == 'VALIDATION' and single and srv.race_id:
                try:
                    srv.call('chipPush', {'race_id': srv.race_id, 'lines': [], 'src': args.src, 'info': info})
                    store.reject(batch[0])
                    store.drop(1)
                    log('Řádek odmítnut (%s): %s – uložen do %s' % (e, batch[0][:80], os.path.basename(store.rf)))
                    continue
                except (ApiErr, NetErr):
                    pass
            log('Server: %s – zkusím znovu za 15 s.%s' % (e, ' Ve frontě %d.' % store.size() if store.size() else ''))
            if e.code == 'VALIDATION' and not srv.race_id:
                log('  Zkontrolujte zkratku závodu a PIN čipové časomíry (platnost PINu).')
            STOP.wait(15)
        except NetErr as e:
            fails += 1
            wait = min(30, 2 ** min(fails, 5))
            if fails == 1 or fails % 5 == 0:
                log('Server nedostupný (%s) – průjezdy čekají ve frontě (%d), zkouším znovu.' % (e, store.size()))
            STOP.wait(wait)


# ---------------------------------------------------------------- spuštění

def ask(prompt, default=''):
    v = input('%s%s: ' % (prompt, ' [%s]' % default if default else '')).strip()
    return v or default


def main():
    ap = argparse.ArgumentParser(description='Most čipové časomíry – SUP závody', formatter_class=argparse.RawDescriptionHelpFormatter, epilog=__doc__)
    ap.add_argument('--server', help='adresa aplikace, např. https://suprace.tomh.cz')
    ap.add_argument('--zavod', help='zkratka závodu (z adresy veřejného webu závodu)')
    ap.add_argument('--pin', help='PIN čipové časomíry (bez parametru se zeptá)')
    src = ap.add_mutually_exclusive_group()
    src.add_argument('--dekoder', metavar='IP[:PORT]', help='dekodér RACE RESULT (port 3601)')
    src.add_argument('--tcp', metavar='IP:PORT', help='jiná časomíra posílající řádky průjezdů po síti')
    src.add_argument('--soubor', metavar='CESTA', help='soubor průjezdů, který časomíra průběžně doplňuje')
    src.add_argument('--zkusebni-dekoder', action='store_true', help='spustí zkušební dekodér na tomto počítači')
    ap.add_argument('--prikaz', default='', help='u --tcp: úvodní příkaz(y) po připojení, víc oddělte |')
    ap.add_argument('--od', type=int, help='u dekodéru: číst od průjezdu číslo N (jinak od posledního přečteného)')
    ap.add_argument('--jen-nove', action='store_true', help='u dekodéru při prvním spuštění: jen průjezdy od teď (bez starších)')
    ap.add_argument('--interval', type=float, default=1.0, help='jak často se ptát na nové průjezdy (s)')
    ap.add_argument('--src', default='most', help='označení zdroje u průjezdů v administraci')
    ap.add_argument('--port', type=int, help='u zkušebního dekodéru: port (3601)')
    ap.add_argument('--sit', action='store_true', help='u zkušebního dekodéru: přijímat spojení i z jiných počítačů')
    ap.add_argument('--cipy', help='u zkušebního dekodéru: čipy pro automatické průjezdy, např. A100,B200')
    ap.add_argument('--kazdych', type=float, default=5.0, help='u zkušebního dekodéru: průjezd každých N s')
    args = ap.parse_args()
    if sys.version_info < (3, 8):
        print('Potřebujete Python 3.8 nebo novější.')
        return 2
    if args.zkusebni_dekoder:
        test_decoder(args)
        return 0

    interactive = not (args.server and args.zavod and (args.dekoder or args.tcp or args.soubor))
    if interactive:
        print('Most čipové časomíry %s – SUP závody. Údaje najdete v administraci: Nastavení → Čipová časomíra.\n' % VER)
        args.server = args.server or ask('Adresa aplikace (např. https://suprace.tomh.cz)')
        args.zavod = args.zavod or ask('Zkratka závodu')
        if not (args.dekoder or args.tcp or args.soubor):
            k = ask('Zdroj průjezdů: 1 = dekodér RACE RESULT, 2 = jiná časomíra po síti, 3 = soubor', '1')
            if k == '2':
                args.tcp = ask('Adresa a port časomíry (IP:PORT)')
            elif k == '3':
                args.soubor = ask('Cesta k souboru průjezdů')
            else:
                args.dekoder = ask('IP adresa dekodéru', '192.168.1.10')
    pin = args.pin or os.environ.get('SUP_PIN') or getpass.getpass('PIN čipové časomíry: ')
    srv = Server(args.server, args.zavod.strip(), pin.strip())
    store = Store(args.zavod.strip())
    try:
        srv.login()
    except ApiErr as e:
        print('Přihlášení se nepovedlo: %s' % e)
        print('Zkontrolujte zkratku závodu a PIN čipové časomíry (a jeho platnost).')
        return 3
    except NetErr as e:
        print('Server %s nedostupný (%s) – most poběží dál a průjezdy odešle, až bude spojení.' % (srv.api, e))
    else:
        log('Přihlášeno do závodu %s.' % srv.race_name)
    if store.size():
        log('Ve frontě čeká %d neodeslaných průjezdů z minula – odešlu je.' % store.size())

    if args.dekoder:
        target, a = source_raceresult, args.dekoder
    elif args.tcp:
        target, a = source_tcp, args.tcp
    else:
        target, a = source_file, args.soubor
    threading.Thread(target=target, args=(store, a, args), daemon=True).start()
    threading.Thread(target=sender, args=(srv, store, args), daemon=True).start()
    log('Most běží. Ukončení Ctrl+C.')
    try:
        while not STOP.wait(1):
            pass
    except KeyboardInterrupt:
        STOP.set()
    store.save_state()
    n = store.size()
    print('\nUkončeno.' + (' Neodeslané průjezdy (%d) zůstávají ve frontě a odešlou se po dalším spuštění.' % n if n else ''))
    return 0


if __name__ == '__main__':
    try:
        code = main()
    except KeyboardInterrupt:
        code = 0
    if code and len(sys.argv) == 1:
        input('\nEnter = zavřít okno')
    sys.exit(code)
