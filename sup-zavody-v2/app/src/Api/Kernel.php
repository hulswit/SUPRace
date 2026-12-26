<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Auth;
use Sup\Core\Config;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Maintenance;
use Sup\Core\Throttle;

/**
 * Jediný vstup JSON API (public/api.php): POST {fn, args}. Každá funkce je popsaná v modulu (MODULES):
 *   auth:  public | user | admin | roles:<r1>,<r2> | race (args.race_id + přístup k závodu) | racer (účet závodníka, 2.9.1)
 *   write: true = zápis (CSRF u přihlášených, údržba, zámek offline, transakce, rev závodu)
 *   args:  popis vstupů (Schema), ret: TypeScript typ výsledku, rate: [počet, sekund, 'ip'|'ip+<pole>']
 *   pre:   true = funguje i před instalací (jen install a status)
 *   run:   fn(array $args): mixed
 */
final class Kernel
{
    /** 2.9.46: funkce mimo závod, které smí i PIN správy závodu (formulář přihlášky, záznam změn – ten jen pro svůj závod). */
    private const MANAGE_FNS = ['personSearch', 'clubsList', 'auditList'];
    /** …a funkce závodu, které PIN správy nesmí: zprávu účastníkům posílá jen přihlášený pořadatel. */
    private const MANAGE_DENY = ['raceMessageSend', 'raceDelete'];
    /** 2.9.95: PIN Registrace (dřív Prezentace) – celá záložka Registrace svého závodu (přihlášky, platby, čísla, hromadné přihlášky, nasazení, tisk). */
    private const DESK_FNS = ['raceGet', 'entriesList', 'entrySave', 'entryCancel', 'entriesBulk', 'entriesEdit', 'entryBib', 'entryPresent', 'bibsAssign',
        'paySharedSet', 'payInfo', 'payMail', 'bulkPreview', 'bulkSave', 'bulkTemplate', 'clubCreate', 'clubRoster', 'rankingOp', 'rankingSet', 'timingState',
        'personSearch', 'clubsList'];

    public const MODULES = [SystemApi::class, UsersApi::class, RacesApi::class, EntriesApi::class, PersonsApi::class, ImportApi::class, RegApi::class, TimingApi::class, HeatsApi::class, RelayApi::class, OfflineApi::class, PublicApi::class, ResultsApi::class, FedApi::class, CupApi::class, ParaApi::class, EntryToolsApi::class, OpsApi::class, PayApi::class, RacerApi::class, ClubApi::class, NotifyApi::class, RankReqApi::class, CamApi::class, ChipApi::class];

    private static ?array $fns = null;
    private static bool $lazy = false;

    /** @return array<string,array> */
    public static function fns(): array
    {
        if (self::$fns !== null) return self::$fns;
        $all = [];
        foreach (self::MODULES as $m) foreach ($m::fns() as $name => $def) {
            if (isset($all[$name])) throw new \LogicException("Funkce $name je dvakrát");
            $def += ['auth' => 'user', 'write' => false, 'args' => [], 'ret' => 'unknown', 'pre' => false];
            $all[$name] = $def;
        }
        return self::$fns = $all;
    }

    /** Obslouží HTTP požadavek a vypíše JSON. */
    public static function serve(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        $lang = (string)($_SERVER['HTTP_X_LANG'] ?? 'cs');
        I18n::set($lang);
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new ApiError('UNKNOWN_FN');
            // vlastní hlavička = prohlížeč ji z cizí stránky neposlat bez CORS (ochrana i pro funkce bez relace)
            if (($_SERVER['HTTP_X_SUP'] ?? '') !== '2') throw new ApiError('CSRF');
            $body = json_decode((string)file_get_contents('php://input'), true);
            if (!is_array($body) || !is_string($body['fn'] ?? null)) throw new ApiError('UNKNOWN_FN');
            $res = self::call($body['fn'], $body['args'] ?? []);
            echo json_encode(['ok' => true, 'res' => $res], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            // plánované úlohy náhradně (bez cronu hostingu): po odpovědi přihlášenému uživateli, nejvýš 1× za hodinu
            if (Config::installed() && Auth::user() !== null) { self::$lazy = true; }
        } catch (ApiError $e) {
            http_response_code($e->http());
            echo json_encode(['ok' => false, 'code' => $e->errCode, 'error' => $e->getMessage(), 'fields' => (object)$e->fields] + $e->extra, JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            error_log('[sup2] ' . $e);
            if (defined('DATA_DIR') && is_dir(DATA_DIR)) @file_put_contents(DATA_DIR . '/error.log', date('c') . ' ' . ($body['fn'] ?? '?') . ': ' . get_class($e) . ': ' . $e->getMessage()
                . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
            http_response_code(500);
            echo json_encode(['ok' => false, 'code' => 'SERVER', 'error' => I18n::t('err.SERVER')], JSON_UNESCAPED_UNICODE);
        }
        \Sup\Domain\NotifyRace::afterResponse();   // 2.9.13: upozornění v den závodu (nasazení, start, výsledek, dojezd)
        \Sup\Domain\Notify::afterResponse();   // 2.9.6: upozornění zařazená tímto požadavkem odejdou hned po odpovědi
        if (self::$lazy) { self::$lazy = false; \Sup\Ops\Cron::lazy(); }
    }

    /** Volání funkce (i z testů a nástrojů). */
    public static function call(string $fn, mixed $rawArgs): mixed
    {
        $def = self::fns()[$fn] ?? throw new ApiError('UNKNOWN_FN');
        if (!Config::installed()) {
            if (!$def['pre']) throw new ApiError('NOT_INSTALLED');
        } else {
            if ($def['pre'] && $def['write']) throw new ApiError('INSTALLED');   // instalace jen jednou
            Db::migrate();
        }
        $user = Config::installed() ? Auth::user() : null;
        if ($user) I18n::set($_SERVER['HTTP_X_LANG'] ?? $user['lang']);
        // oprávnění se kontroluje dřív než vstupy (nepřihlášený se nedozví nic o tvaru funkce)
        $auth = $def['auth'];
        $sess = null;
        $racer = null;
        if ($auth === 'racer') {
            // účet závodníka na veřejném webu (2.9.1): vlastní relace a vlastní CSRF, s administrací nesouvisí
            $racer = \Sup\Domain\Racers::load() ?? throw new ApiError('AUTH', I18n::t('racer.auth'));
            if ($def['write'] && !hash_equals($racer['session']['csrf'], (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) throw new ApiError('CSRF');
        } elseif ($auth !== 'public') {
            $sess = Auth::session();
            if (!$sess) throw new ApiError('AUTH');
            // 2.9.46: PIN správy závodu smí jako pořadatel funkce závodu (auth race) a pár pomocných (hledání osob, kluby, záznam změn)
            $manage = $sess['kind'] === 'pin' && ($sess['pin_kind'] ?? '') === 'manage' && !in_array($fn, self::MANAGE_DENY, true)
                && ($auth === 'race' || in_array($fn, self::MANAGE_FNS, true));
            $deskPin0 = $sess['kind'] === 'pin' && ($sess['pin_kind'] ?? '') === 'desk' && in_array($fn, self::DESK_FNS, true);   // 2.9.95: PIN Registrace – clubsList
            if ($auth === 'user' && !$user && !$manage && !$deskPin0) throw new ApiError('FORBIDDEN');
            // relace PINu časomíry smí jen funkce označené 'pin' – žádné kontakty, nastavení ani správa
            // 2.9.81: PIN čipové časomíry (most z dekodéru) smí jen funkce označené 'chip'
            $chipPin = $sess['kind'] === 'pin' && ($sess['pin_kind'] ?? '') === 'chip';
            if ($chipPin && empty($def['chip'])) throw new ApiError('FORBIDDEN');
            // 2.9.89: PIN prezentace; od 2.9.95 PIN Registrace – jen funkce záložky Registrace svého závodu (DESK_FNS, 'desk'), žádné nastavení ani jiné záložky
            $deskPin = $sess['kind'] === 'pin' && ($sess['pin_kind'] ?? '') === 'desk';
            if ($deskPin && empty($def['desk']) && !in_array($fn, self::DESK_FNS, true)) throw new ApiError('FORBIDDEN');
            if ($sess['kind'] === 'pin' && empty($def['pin']) && !$manage && !$chipPin && !$deskPin) throw new ApiError('FORBIDDEN');
            if ($auth === 'admin' && !Auth::isAdmin()) throw new ApiError('FORBIDDEN');
            if (str_starts_with($auth, 'roles:') && !$manage && !$deskPin && !Auth::hasRole(...explode(',', substr($auth, 6)))) throw new ApiError('FORBIDDEN');
        }
        $args = Schema::check($def['args'], $rawArgs ?? []);
        if ($sess) {
            if ($auth === 'race') {
                $rid = $args['race_id'] ?? throw new \LogicException("$fn: auth race bez race_id");
                $ok = $sess['kind'] === 'pin' ? $sess['race_id'] === $rid : Auth::canRace($rid);
                // správce federace bez přiřazení k závodu: jen čtecí funkce označené 'fed' (registrace bez kontaktů a plateb, výsledky)
                if (!$ok && !$def['write'] && !empty($def['fed']) && Auth::fedViewer($rid)) $ok = true;
                if (!$ok) throw new ApiError('FORBIDDEN');
            }
            if ($def['write']) Auth::checkCsrf();
        }
        if ($def['write'] && Maintenance::on() && empty($def['maint'])) throw new ApiError('MAINTENANCE');

        if (isset($def['rate']) && Config::installed()) {
            [$n, $sec, $by] = $def['rate'] + [2 => 'ip'];
            $key = $fn . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli');
            if (str_starts_with($by, 'ip+')) $key .= '|' . mb_strtolower((string)($args[substr($by, 3)] ?? ''));
            Throttle::hit($key, $n, $sec);
        }

        if ($racer) Auth::$as = 'r:' . $racer['account']['id'];
        try { return self::exec($def, $args); } finally { if ($racer) Auth::$as = null; }
    }

    private static function exec(array $def, array $args): mixed
    {
        if (!$def['write']) return ($def['run'])($args);
        if (($def['tx'] ?? true) === false) return ($def['run'])($args);   // funkce si transakci řídí sama (přesun dat)
        return Db::tx(function () use ($def, $args) {
            $rid = $args['race_id'] ?? null;
            if ($rid !== null && empty($def['lockOk'])) {
                $lock = Db::val('SELECT lock_device FROM races WHERE id = ?', [$rid]);
                if ($lock && ($_SERVER['HTTP_X_DEVICE'] ?? '') !== $lock) throw new ApiError('OFFLINE');
            }
            $r = ($def['run'])($args);
            // 'rev' => false: funkce si změnu závodu ohlásí sama (2.9.81: průběžné hlášení mostu čipů bez nových dojezdů nic nemění)
            if ($rid !== null && ($def['rev'] ?? true)) { Db::exec('UPDATE races SET rev = rev + 1 WHERE id = ?', [$rid]); \Sup\Domain\NotifyRace::touch((string)$rid); }
            return $r;
        });
    }

    /** Pro testy. */
    public static function reset(): void { self::$fns = null; }
}
