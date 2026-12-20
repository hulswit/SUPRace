<?php
declare(strict_types=1);

namespace Sup\Api;

use Sup\Core\Audit;
use Sup\Core\Auth;
use Sup\Core\Db;
use Sup\Core\I18n;
use Sup\Core\Ulid;
use Sup\Domain\Clubs;
use Sup\Domain\Persons;
use Sup\Domain\Rows;
use Sup\Domain\Template;
use Sup\Privacy\Privacy;

/** Přihlášky závodu (pořadatel závodu a správce): seznam, uložení s osobou, odhlášení, hledání osob v registru. */
final class EntriesApi
{
    public static function personArgs(): array
    {
        return [
            'first_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
            'last_name' => ['type' => 'string', 'min' => 1, 'max' => 80],
            'gender' => ['type' => 'enum', 'values' => ['M', 'F', 'X']],
            'birth_year' => ['type' => 'int', 'min' => 1900, 'max' => 2100, 'opt' => true, 'null' => true],
            'nation' => ['type' => 'string', 'max' => 3, 'opt' => true, 'def' => ''],
            'club' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
            'member_no' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
            'email' => ['type' => 'email', 'opt' => true, 'def' => ''],
            'phone' => ['type' => 'string', 'max' => 30, 'opt' => true, 'def' => ''],
            'para_class' => ['type' => 'enum', 'values' => ['', ...Template::PD], 'opt' => true, 'def' => ''],
            'consent_gdpr' => ['type' => 'bool', 'opt' => true],
        ];
    }

    public static function fns(): array
    {
        return [
            'entriesList' => [
                'auth' => 'race',
                'args' => ['race_id' => 'ulid'],
                'ret' => Types::ENTRY . '[]',
                'run' => fn(array $a) => Rows::entries($a['race_id']),
            ],
            'entrySave' => [
                'auth' => 'race', 'write' => true,
                'args' => [
                    'race_id' => 'ulid',
                    'id' => ['type' => 'ulid', 'opt' => true],
                    'person_id' => ['type' => 'ulid', 'opt' => true],
                    'person' => ['type' => 'object', 'props' => self::personArgs()],
                    'category_id' => 'ulid',
                    'bib' => ['type' => 'int', 'min' => 1, 'max' => 9999, 'opt' => true, 'null' => true],
                    'events' => ['type' => 'array', 'of' => ['type' => 'string', 'max' => 3], 'max' => 7],
                    'status' => ['type' => 'enum', 'values' => ['ok', 'check', 'cancelled'], 'opt' => true, 'def' => 'ok'],
                    'paid' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'pay_method' => ['type' => 'enum', 'values' => ['', 'online', 'cash'], 'opt' => true, 'def' => ''],
                    'vs' => ['type' => 'string', 'max' => 20, 'opt' => true, 'def' => ''],
                    'note' => ['type' => 'string', 'max' => 2000, 'opt' => true, 'def' => ''],
                    'team_name' => ['type' => 'string', 'max' => 120, 'opt' => true, 'def' => ''],
                    'consent_publish' => ['type' => 'bool', 'opt' => true, 'def' => false],
                    'consent_photo' => ['type' => 'bool', 'opt' => true, 'def' => false],
                ],
                'ret' => Types::ENTRY,
                'run' => fn(array $a) => self::save($a),
            ],
            'entryCancel' => [
                'auth' => 'race', 'write' => true,
                'args' => ['race_id' => 'ulid', 'id' => 'ulid', 'cancel' => 'bool'],
                'ret' => Types::ENTRY,
                'run' => function (array $a) {
                    $n = Db::update('entries', ['status' => $a['cancel'] ? 'cancelled' : 'ok', 'updated_at' => time()], 'id = ? AND race_id = ?', [$a['id'], $a['race_id']]);
                    if (!$n) throw new ApiError('NOT_FOUND');
                    Audit::log($a['cancel'] ? 'entry.cancel' : 'entry.restore', $a['id'], [], $a['race_id']);
                    return Rows::entries($a['race_id'], $a['id'])[0];
                },
            ],
            'personSearch' => [
                'auth' => 'roles:admin,organizer,judge',
                'args' => ['q' => ['type' => 'string', 'min' => 2, 'max' => 80]],
                'ret' => '{ id: string; first_name: string; last_name: string; gender: "M" | "F" | "X"; birth_year: number | null; nation: string; club: string | null; member_no: string | null }[]',
                'run' => function (array $a) {
                    // bez kontaktů (pohled export) – pořadatel jen vybírá osobu do přihlášky
                    $out = [];
                    foreach (Persons::search($a['q'], 15) as $p) {
                        $v = Privacy::view('person', array_intersect_key($p, array_flip(['id', 'first_name', 'last_name', 'gender', 'birth_year', 'nation', 'club', 'member_no'])), 'export');
                        $out[] = $v + ['member_no' => null];
                    }
                    return $out;
                },
            ],
        ];
    }

    private static function save(array $a): array
    {
        $rid = $a['race_id'];
        $cat = Db::one('SELECT * FROM categories WHERE id = ? AND race_id = ?', [$a['category_id'], $rid])
            ?? throw new ApiError('VALIDATION', I18n::t('entry.category'), ['category_id' => I18n::t('entry.category')]);
        $events = Db::all('SELECT id, code FROM race_events WHERE race_id = ?', [$rid]);
        $evIds = [];
        foreach ($events as $e) if (in_array($e['code'], $a['events'], true)) $evIds[] = $e['id'];
        if (!$evIds) throw new ApiError('VALIDATION', I18n::t('entry.events'), ['events' => I18n::t('entry.events')]);

        $old = isset($a['id']) ? (Db::one('SELECT * FROM entries WHERE id = ? AND race_id = ?', [$a['id'], $rid]) ?? throw new ApiError('NOT_FOUND')) : null;
        $pid = $old['person_id'] ?? ($a['person_id'] ?? null);
        if ($pid && !Db::val('SELECT 1 FROM persons WHERE id = ?', [$pid])) throw new ApiError('NOT_FOUND');
        $pid = Persons::save($pid, $a['person'], 'admin', $rid);

        if (Db::val('SELECT 1 FROM entries WHERE race_id = ? AND person_id = ? AND id IS NOT ?', [$rid, $pid, $old['id'] ?? null]))
            throw new ApiError('VALIDATION', I18n::t('entry.dup'));
        $bib = $a['bib'] ?? null;
        if ($bib !== null) {
            $who = Db::one("SELECT p.first_name, p.last_name FROM entries e JOIN persons p ON p.id = e.person_id
                WHERE e.race_id = ? AND e.bib = ? AND e.group_id IS ? AND e.status <> 'cancelled' AND e.id IS NOT ?", [$rid, $bib, $cat['group_id'], $old['id'] ?? null]);
            if ($who) { $m = I18n::t('entry.bib_dup', ['n' => $bib, 'who' => $who['first_name'] . ' ' . $who['last_name']]); throw new ApiError('VALIDATION', $m, ['bib' => $m]); }
        }
        $now = time();
        $row = ['person_id' => $pid, 'category_id' => $cat['id'], 'group_id' => $cat['group_id'], 'bib' => $bib, 'status' => $a['status'],
            'paid' => (int)$a['paid'], 'pay_method' => $a['pay_method'], 'vs' => $a['vs'] ?: null, 'note' => $a['note'] ?: null, 'team_name' => $a['team_name'],
            'consent_publish' => (int)$a['consent_publish'], 'consent_photo' => (int)$a['consent_photo'], 'updated_at' => $now];
        if ($a['paid'] && !($old['paid'] ?? 0)) $row['paid_at'] = date('Y-m-d');
        if ($old) {
            Db::update('entries', $row, 'id = ?', [$old['id']]);
            $id = $old['id'];
            foreach (['publish' => 'public', 'photo' => 'photo'] as $k => $kind)
                if ((int)$old['consent_' . $k] !== (int)$a['consent_' . $k]) Persons::consent($pid, $kind, (bool)$a['consent_' . $k], 'admin', $rid, $id);
        } else {
            $id = Ulid::new();
            $seq = (int)Db::val('SELECT COALESCE(MAX(seq), 0) + 1 FROM entries WHERE race_id = ?', [$rid]);
            Db::insert('entries', $row + ['id' => $id, 'race_id' => $rid, 'seq' => $seq, 'source' => 'admin', 'fee' => 0, 'currency' => 'CZK', 'created_at' => $now]);
            Persons::consent($pid, 'public', (bool)$a['consent_publish'], 'admin', $rid, $id);
            if ($a['consent_photo']) Persons::consent($pid, 'photo', true, 'admin', $rid, $id);
            // souhlas s veřejným zobrazením platí i pro osobu (poslední stav)
        }
        Db::update('persons', ['consent_publish' => (int)$a['consent_publish'], 'consent_photo' => (int)$a['consent_photo']], 'id = ?', [$pid]);
        Db::exec('DELETE FROM entry_events WHERE entry_id = ?', [$id]);
        foreach ($evIds as $ev) Db::insert('entry_events', ['entry_id' => $id, 'event_id' => $ev]);
        Audit::log($old ? 'entry.save' : 'entry.new', $id, ['bib' => $bib, 'category' => $cat['name'], 'events' => $a['events'], 'paid' => $a['paid'], 'status' => $a['status']], $rid);
        return Rows::entries($rid, $id)[0];
    }
}
