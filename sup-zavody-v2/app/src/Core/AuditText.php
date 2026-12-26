<?php
declare(strict_types=1);

namespace Sup\Core;

/**
 * Čitelný záznam změn (2.9.8, jako 0.21 „Záznam změn“): název akce, podrobnosti a koho se záznam týká – česky nebo anglicky.
 * Jediné místo převodu pro záznam změn v administraci, poslední změny v přehledu závodu i export.
 * Změny se ukládají jako {pole: [staré, nové]} (klíč 'changes', u starších záznamů známé klíče); interní ID se nezobrazují.
 */
final class AuditText
{
    /** akce => [cs, en] */
    public const ACTIONS = [
        'install' => ['Instalace aplikace', 'App installed'],
        'login' => ['Přihlášení', 'Signed in'], 'login.pin' => ['Přihlášení PINem', 'Signed in with PIN'],
        'user.new' => ['Nový uživatel', 'New user'], 'user.invite' => ['Pozvánka e-mailem', 'Invitation by e-mail'], 'user.invite_accept' => ['Heslo z pozvánky nastaveno', 'Password set from invitation'], 'user.save' => ['Úprava uživatele', 'User edited'], 'user.me' => ['Úprava vlastního účtu', 'Own account edited'],
        'user.password' => ['Změna hesla', 'Password changed'],
        'org.save' => ['Nastavení organizace', 'Organisation settings'], 'org.logo' => ['Logo organizace', 'Organisation logo'], 'mail.settings' => ['Nastavení e-mailů', 'E-mail settings'], 'mail.test' => ['Zkušební e-mail', 'Test e-mail'],
        'fed.settings' => ['Nastavení federace', 'Federation settings'], 'ops.settings' => ['Nastavení plánovaných úloh', 'Scheduled task settings'],
        'maint.on' => ['Zapnutí údržby', 'Maintenance on'], 'maint.off' => ['Vypnutí údržby', 'Maintenance off'], 'maint.extend' => ['Prodloužení údržby', 'Maintenance extended'],
        'backup.create' => ['Záloha databáze', 'Database backup'], 'transfer.export' => ['Soubor přenosu závodníků', 'Athlete transfer file'], 'transfer.upload' => ['Nahrání přenosu závodníků', 'Athlete transfer uploaded'], 'transfer.import' => ['Import přenosu závodníků', 'Athlete transfer imported'], 'transfer.delete' => ['Smazání souboru přenosu', 'Transfer file deleted'], 'backup.delete' => ['Smazání zálohy', 'Backup deleted'], 'backup.restore' => ['Obnova databáze ze zálohy', 'Database restored from backup'],
        'log.clear' => ['Vymazání chybového logu', 'Error log cleared'], 'audit.export' => ['Export záznamu změn', 'Change log export'],
        'ops.data_move' => ['Přesun dat mimo web', 'Data moved outside the web'], 'ops.data_move_fail' => ['Přesun dat selhal', 'Data move failed'], 'ops.data_old_delete' => ['Smazání staré složky dat', 'Old data folder deleted'],
        'import.upload' => ['Nahrání databáze 0.21', 'Version 0.21 database uploaded'], 'import.v1' => ['Převod dat z 0.21', 'Data import from 0.21'], 'import.v1_accounts' => ['Převod účtů a trenérů z 0.21', 'Accounts and coaches import from 0.21'],
        'race.new' => ['Založení závodu', 'Race created'], 'race.create' => ['Založení závodu mimo aplikaci', 'External race created'], 'race.save' => ['Úprava závodu', 'Race edited'], 'race.bibs' => ['Nastavení startovních čísel', 'Start number settings'], 'race.ready' => ['Podmínky připravenosti ke startu', 'Start readiness conditions'],
        'race.update' => ['Úprava závodu mimo aplikaci', 'External race edited'], 'race.delete' => ['Smazání závodu', 'Race deleted'], 'race.archive' => ['Archivace závodu', 'Race archived'],
        'race.access' => ['Pořadatelé závodu', 'Race organizers'], 'race.reg' => ['Přihlášky a startovné', 'Entries and fees settings'], 'race.series' => ['Zařazení do seriálu', 'Series assignment'],
        'race.ranking' => ['Ranking závodu', 'Race ranking'], 'race.message' => ['Zpráva účastníkům', 'Message to participants'],
        'pin.new' => ['Nový PIN', 'New PIN'], 'pin.save' => ['Úprava PINu', 'PIN edited'], 'pin.delete' => ['Smazání PINu', 'PIN deleted'], 'pin.show' => ['Zobrazení PINu', 'PIN shown'],
        'entry.new' => ['Nový závodník', 'New entry'], 'entry.save' => ['Úprava přihlášky', 'Entry edited'], 'entry.web' => ['Online přihláška', 'Online entry'],
        'entry.web_update' => ['Online přihláška (aktualizace)', 'Online entry (update)'], 'entry.cancel' => ['Odhlášení závodníka', 'Entry withdrawn'], 'entry.restore' => ['Obnovení přihlášky', 'Entry restored'],
        'entry.off' => ['Odhlášení z účtu závodníka', 'Withdrawn from athlete account'], 'entry.racer_events' => ['Změna disciplín z účtu závodníka', 'Events changed from athlete account'],
        'entry.bulk' => ['Hromadná akce v registraci', 'Bulk action in registration'], 'entry.bulk_edit' => ['Hromadná úprava', 'Bulk edit'], 'entry.bulk_undo' => ['Vrácení hromadné úpravy', 'Bulk edit undone'], 'entry.bulk_file' => ['Hromadná přihláška ze souboru', 'Bulk entry from file'],
        'entry.club_create' => ['Hromadná přihláška z databáze', 'Bulk entry from database'], 'entry.club' => ['Přihláška od klubu (web)', 'Club entry (web)'], 'entry.club_edit' => ['Úprava přihlášky klubem (web)', 'Entry edited by club (web)'],
        'entry.bibs' => ['Přidělení startovních čísel', 'Bibs assigned'], 'entry.present' => ['Prezentace', 'Check-in'], 'entry.unpresent' => ['Zrušení prezentace', 'Check-in cancelled'], 'entry.ranking' => ['Nasazení (ranking)', 'Seeding (ranking)'], 'entry.ranking_group' => ['Nasazení skupiny', 'Group seeding'],
        'pay.shared' => ['Společná platba', 'Shared payment'], 'pay.shared_off' => ['Zrušení společné platby', 'Shared payment cancelled'], 'pay.mail' => ['Platební údaje e-mailem', 'Payment details by e-mail'],
        'person.save' => ['Úprava závodníka', 'Athlete edited'], 'person.merge' => ['Sloučení závodníků', 'Athletes merged'], 'person.change_ok' => ['Schválena žádost o opravu', 'Correction request approved'],
        'person.change_no' => ['Zamítnuta žádost o opravu', 'Correction request rejected'], 'club.new' => ['Nový klub', 'New club'], 'club.save' => ['Úprava klubu', 'Club edited'], 'club.merge' => ['Sloučení klubů', 'Clubs merged'], 'person.not_dup' => ['Nejde o duplicitu', 'Not a duplicate'], 'club.not_same' => ['Nejde o stejný klub', 'Not the same club'],
        'heats.format' => ['Formát rozjížděk', 'Heat format'], 'heats.seed' => ['Nasazení rozjížděk', 'Heats seeded'], 'heats.advance' => ['Další kolo rozjížděk', 'Next heat round'],
        'heats.undo' => ['Smazání kola rozjížděk', 'Heat round deleted'], 'heats.move' => ['Přesun do jiné rozjížďky', 'Moved to another heat'], 'heats.add' => ['Zařazení do rozjížďky', 'Added to heat'],
        'schedule.save' => ['Harmonogram', 'Schedule'], 'schedule.order' => ['Pořadí jízd v harmonogramu', 'Schedule order'],
        'ld.waves' => ['Startovní vlny long distance', 'Long distance waves'], 'relay.cfg' => ['Nastavení štafety', 'Relay settings'], 'relay.team' => ['Tým štafety', 'Relay team'],
        'relay.delete' => ['Smazání týmu štafety', 'Relay team deleted'], 'relay.paid' => ['Platba týmu štafety', 'Relay team payment'],
        'cup.cfg' => ['Nastavení soutěže klubů', 'Club cup settings'], 'cup.team' => ['Soupiska soutěže klubů', 'Club cup roster'], 'para.cfg' => ['Nastavení para', 'Para settings'],
        'results.cfg' => ['Nastavení výsledků', 'Results settings'], 'results.export' => ['Export výsledků', 'Results export'],
        'offline.checkout' => ['Převzetí závodu do notebooku', 'Race checked out to laptop'], 'offline.cancel' => ['Zrušení převzetí do notebooku', 'Laptop checkout cancelled'],
        'offline.install' => ['Závod založen na notebooku', 'Race installed on laptop'], 'offline.return_pack' => ['Vrácení závodu z notebooku', 'Race returned from laptop'], 'offline.import' => ['Nahrání výsledků z notebooku', 'Laptop results uploaded'],
        'series.create' => ['Nový seriál', 'New series'], 'series.update' => ['Úprava seriálu', 'Series edited'], 'series.delete' => ['Smazání seriálu', 'Series deleted'],
        'series.recalc' => ['Přepočet seriálu', 'Series recalculated'], 'series.export' => ['Export seriálu', 'Series export'], 'series.ranking' => ['Seriál v rankingu', 'Series in ranking'],
        'points.create' => ['Nový bodovací systém', 'New point system'], 'points.update' => ['Úprava bodovacího systému', 'Point system edited'], 'points.delete' => ['Smazání bodovacího systému', 'Point system deleted'],
        'points.default' => ['Výchozí bodovací systém', 'Default point system'], 'points.export' => ['Export bodovacího systému', 'Point system export'], 'fed.ranking' => ['Nastavení rankingu', 'Ranking settings'], 'fed.link' => ['Spojení závodníků v seriálech', 'Athletes linked in series'],
        'ranking.export' => ['Export rankingu', 'Ranking export'],
        'rank_request.create' => ['Žádost o započítání do rankingu', 'Ranking request'], 'rank_request.approve' => ['Schválena žádost o ranking', 'Ranking request approved'],
        'rank_request.reject' => ['Zamítnuta žádost o ranking', 'Ranking request rejected'], 'rank_request.cancel' => ['Zrušena žádost o ranking', 'Ranking request cancelled'], 'ext.import' => ['Import výsledků', 'Results import'], 'ext.delete' => ['Smazání importovaných výsledků', 'Imported results deleted'],
        'racer.login' => ['Přihlášení závodníka', 'Athlete signed in'], 'racer.create' => ['Nový účet závodníka', 'New athlete account'], 'racer.offer' => ['Nabídka účtu po přihlášce', 'Account offered after entry'],
        'racer.link' => ['Propojení účtu se závodníkem', 'Account linked to athlete'], 'racer.link_admin' => ['Propojení účtu správcem', 'Account linked by admin'], 'racer.claim' => ['Žádost o propojení účtu', 'Account link request'],
        'racer.save' => ['Úprava údajů závodníkem', 'Details edited by athlete'], 'racer.consent' => ['Změna souhlasu závodníkem', 'Consent changed by athlete'], 'racer.photo' => ['Fotka z účtu závodníka', 'Photo from athlete account'],
        'racer.change_request' => ['Žádost o opravu údajů', 'Correction request'], 'racer.email' => ['Změna e-mailu účtu', 'Account e-mail changed'], 'racer.password' => ['Změna hesla závodníka', 'Athlete password changed'],
        'racer.password_reset' => ['Obnova hesla závodníka', 'Athlete password reset'], 'racer.logout_all' => ['Odhlášení závodníka ze všech zařízení', 'Athlete signed out everywhere'],
        'racer.export' => ['Export údajů závodníka', 'Athlete data export'], 'racer.delete' => ['Zrušení účtu závodníka', 'Athlete account deleted'], 'racer.verify_resend' => ['Potvrzení účtu posláno znovu', 'Account confirmation resent'],
        'racer.resend_admin' => ['Potvrzení účtu posláno znovu (správce)', 'Account confirmation resent (admin)'], 'racer.verify_admin' => ['Účet závodníka potvrzen ručně', 'Athlete account confirmed manually'],
        'coach.request' => ['Žádost o roli správce klubu', 'Club manager role request'], 'coach.approve' => ['Schválena role správce klubu', 'Club manager role approved'],
        'coach.reject' => ['Zamítnuta role správce klubu', 'Club manager role rejected'], 'coach.revoke' => ['Odebrána role správce klubu', 'Club manager role revoked'],
        'cam.upload' => ['Video z cílové kamery', 'Finish camera video'], 'cam.app' => ['Foto finiš z aplikace pro Android', 'Photo finish from Android app'], 'cam.app_video' => ['Video k foto finiši z aplikace', 'Video for app photo finish'], 'cam.rotate' => ['Otočení videa z cíle', 'Finish video rotated'], 'cam.delete' => ['Smazání videa z cíle', 'Finish video deleted'], 'cam.delete_many' => ['Hromadné smazání videí z cíle', 'Finish videos deleted'], 'cam.pair' => ['Video spárováno s rozjížďkou', 'Video paired with heat'], 'cam.unpair' => ['Zrušeno spárování videa', 'Video unpaired'], 'cam.ext' => ['Úprava videa z externí kamery', 'External camera video edited'], 'cam.sync' => ['Srovnání času videa z externí kamery', 'External video time synced'],
        'chip.cfg' => ['Nastavení čipové časomíry', 'Chip timing settings'], 'chip.pairs' => ['Hromadné párování čipů', 'Chips paired in bulk'], 'chip.clear' => ['Smazání čipů / průjezdů', 'Chips / passings deleted'],
        'chip.import' => ['Načtení průjezdů čipů', 'Chip passings loaded'], 'chip.apply' => ['Vyhodnocení průjezdů čipů', 'Chip passings evaluated'], 'chip.export' => ['Stažení párování čipů', 'Chip pairing downloaded'],
        'club_link.create' => ['Odkaz pro klub', 'Club link'], 'club_link.revoke' => ['Zrušen odkaz pro klub', 'Club link revoked'],
    ];

    /** Skupiny pro filtr: klíč => [cs, en, prefixy akcí] */
    public const GROUPS = [
        'auth' => ['Přihlášení', 'Sign-ins', ['login', 'racer.login']],
        'race' => ['Závody', 'Races', ['race.', 'pin.', 'offline.', 'results.', 'cup.', 'para.', 'cam.', 'chip.']],
        'entry' => ['Přihlášky', 'Entries', ['entry.', 'pay.', 'relay.']],
        'heats' => ['Rozjížďky a harmonogram', 'Heats and schedule', ['heats.', 'schedule.', 'ld.']],
        'persons' => ['Závodníci a kluby', 'Athletes and clubs', ['person.', 'club.', 'racer.', 'coach.', 'club_link.']],
        'fed' => ['Federace', 'Federation', ['series.', 'points.', 'fed.', 'ranking.', 'ext.', 'rank_request.']],
        'admin' => ['Uživatelé a nastavení', 'Users and settings', ['user.', 'org.', 'mail.', 'install', 'import.']],
        'ops' => ['Provoz a zálohy', 'Operations and backups', ['maint.', 'backup.', 'ops.', 'log.', 'audit.', 'transfer.']],
    ];

    /** pole => [cs, en] */
    private const FIELDS = [
        'name' => ['Název', 'Name'], 'email' => ['E-mail', 'E-mail'], 'role' => ['Role', 'Role'], 'active' => ['Aktivní', 'Active'], 'lang' => ['Jazyk', 'Language'],
        'password' => ['Heslo', 'Password'], 'label' => ['Popis', 'Label'], 'valid_from' => ['Platí od', 'Valid from'], 'valid_to' => ['Platí do', 'Valid to'], 'size' => ['Velikost', 'Size'], 'rows' => ['Řádků', 'Rows'], 'format' => ['Formát', 'Format'],
        'count' => ['Počet', 'Count'], 'club' => ['Klub', 'Club'], 'expires' => ['Platí do', 'Valid until'], 'added' => ['Přidáno', 'Added'], 'removed' => ['Odebráno', 'Removed'],
        'action' => ['Akce', 'Action'], 'set' => ['Měněno', 'Changed'], 'events' => ['Disciplíny', 'Events'], 'by' => ['Kdo', 'By'], 'seed' => ['Nasazení', 'Seed'],
        'category' => ['Kategorie', 'Category'], 'disc' => ['Disciplína', 'Event'], 'weeks' => ['Období (týdny)', 'Period (weeks)'], 'best' => ['Nejlepších výsledků', 'Best results'],
        'nat' => ['Stát', 'Country'], 'grp' => ['Skupina', 'Group'], 'base' => ['Disciplína', 'Event'], 'transport' => ['Odesílání', 'Sending'], 'host' => ['Server', 'Server'],
        'user' => ['Uživatel', 'User'], 'from' => ['Z', 'From'], 'to' => ['Komu', 'To'], 'ok' => ['V pořádku', 'OK'], 'version' => ['Verze', 'Version'], 'eta' => ['Předpokládaná doba (min)', 'Expected (min)'],
        'backup' => ['Záloha', 'Backup'], 'warnings' => ['Upozornění', 'Warnings'], 'min' => ['Minut', 'Minutes'], 'error' => ['Chyba', 'Error'], 'vs' => ['VS', 'Reference'],
        'users' => ['Pořadatelé', 'Organizers'], 'how' => ['Jak', 'How'], 'days' => ['Po dnech', 'After days'], 'title' => ['Předmět', 'Subject'], 'text' => ['Text', 'Text'],
        'via' => ['Jak poslat', 'Via'], 'n' => ['Příjemců', 'Recipients'], 'acc' => ['S účtem', 'With account'], 'mail' => ['E-mailem', 'By e-mail'], 'series' => ['Seriál', 'Series'],
        'reg_online' => ['Online přihlášky', 'Online entries'], 'reg_until' => ['Uzávěrka', 'Deadline'], 'fees' => ['Ceník', 'Fees'], 'field' => ['Údaj', 'Field'], 'value' => ['Hodnota', 'Value'],
        'kind' => ['Druh', 'Kind'], 'account' => ['Účet', 'Account'], 'sessions' => ['Ukončená přihlášení', 'Ended sessions'], 'photo' => ['Fotka', 'Photo'], 'fields' => ['Údaje', 'Fields'],
        'ref' => ['K datu', 'As of'], 'paid' => ['Zaplaceno', 'Paid'], 'results' => ['Výsledků', 'Results'], 'on' => ['Zapnuto', 'On'], 'races' => ['Závodů', 'Races'],
        'bib' => ['Číslo', 'Bib'], 'perm_off' => ['Jiné číslo než stálé', 'Other than permanent number'], 'chip' => ['Čip', 'Chip'], 'preset' => ['Formát', 'Format'], 'offset' => ['Posun hodin (ms)', 'Clock offset (ms)'], 'dedup' => ['Opakované čtení (s)', 'Repeated read (s)'], 'locs' => ['Místa', 'Locations'], 'sets' => ['Kódy sad čipů', 'Set chip codes'], 'ready_bib' => ['Podmínka: číslo', 'Condition: bib'], 'ready_paid' => ['Podmínka: zaplaceno', 'Condition: paid'], 'ready_present' => ['Podmínka: prezentace', 'Condition: check-in'], 'bibs' => ['Startovní čísla', 'Start numbers'], 'perm' => ['Stálá čísla', 'Permanent numbers'], 'status' => ['Stav', 'Status'], 'pay' => ['Platba', 'Payment'], 'pay_method' => ['Platba', 'Payment'], 'paid_how' => ['Úhrada', 'Paid by'],
        'who' => ['Závodník', 'Athlete'], 'answer' => ['Odpověď', 'Answer'], 'note' => ['Poznámka', 'Note'], 'org' => ['Organizace', 'Organisation'], 'color' => ['Barva hlavičky', 'Header colour'],
        'accent' => ['Zvýraznění', 'Accent'], 'langs' => ['Jazyky webu', 'Website languages'], 'created' => ['Nových', 'New'], 'updated' => ['Aktualizováno', 'Updated'], 'off' => ['Odhlášeno', 'Withdrawn'],
        'consent' => ['Souhlasy', 'Consents'], 'restored' => ['Znovu přihlášen', 'Entered again'], 'claim' => ['Čeká na propojení', 'Waiting for link'], 'places' => ['Míst', 'Places'],
        'skipped' => ['Přeskočeno', 'Skipped'], 'names' => ['Zápisy', 'Names'], 'not_dup' => ['Nejde o duplicitu', 'Not duplicates'], 'club_not_same' => ['Nejde o stejný klub', 'Not the same club'], 'detail' => ['Podrobnosti', 'Details'], 'what' => ['Co', 'What'], 'persons' => ['Osob', 'Persons'], 'discs' => ['Disciplíny', 'Events'], 'members' => ['Členů', 'Members'], 'year' => ['Rok', 'Year'],
        'external' => ['Mimo aplikaci', 'External'], 'force' => ['Přenasazení', 'Re-seeded'], 'op' => ['Operace', 'Operation'], 'src' => ['Zdroj', 'Source'], 'runs' => ['Počet jízd', 'Runs'],
        'first_name' => ['Jméno', 'First name'], 'last_name' => ['Příjmení', 'Last name'], 'gender' => ['Pohlaví', 'Gender'], 'birth_year' => ['Ročník', 'Year of birth'],
        'phone' => ['Telefon', 'Phone'], 'member_no' => ['Členské č.', 'Member no.'], 'discount' => ['Sleva', 'Discount'], 'team_name' => ['Tým', 'Team'],
        'consent_publish' => ['Souhlas se zveřejněním', 'Consent to publish'], 'consent_photo' => ['Souhlas s fotkou', 'Photo consent'], 'place' => ['Místo', 'Place'],
        'date_from' => ['Od', 'From'], 'date_to' => ['Do', 'To'], 'country' => ['Země', 'Country'], 'name_en' => ['Název anglicky', 'English name'], 'web' => ['Web', 'Website'],
        'hidden' => ['Skrytý', 'Hidden'], 'short' => ['Zkratka', 'Short name'], 'main' => ['Hlavní seriál', 'Main series'], 'backup_auto' => ['Denní záloha', 'Daily backup'],
        'backup_keep' => ['Počet záloh', 'Backups kept'], 'auto_archive_days' => ['Archivace po dnech', 'Archive after days'], 'cron_lazy' => ['Náhradní spouštění úloh', 'Fallback task runs'],
        'description' => ['Popis', 'Description'], 'public_url' => ['Web závodu', 'Race website'], 'nation' => ['Stát', 'Country'], 'para_class' => ['Para třída', 'Para class'], 'notif_daily_hour' => ['Hodina denních souhrnů', 'Daily summary hour'], 'place_no' => ['Umístění', 'Place'], 'race' => ['Závod', 'Race'], 'date' => ['Datum', 'Date'], 'stats' => ['Počty', 'Counts'], 'entries' => ['Přihlášek', 'Entries'], 'events_n' => ['Zápisů měření', 'Timing records'],
    ];

    /** hodnoty => [cs, en] */
    private const VALS = [
        'admin' => ['správce', 'admin'], 'organizer' => ['pořadatel', 'organizer'], 'judge' => ['rozhodčí', 'judge'], 'coach' => ['trenér', 'coach'],
        'ok' => ['v pořádku', 'OK'], 'check' => ['ke kontrole', 'to check'], 'cancelled' => ['odhlášen', 'withdrawn'],
        'online' => ['převodem', 'by transfer'], 'cash' => ['hotově', 'in cash'], 'transfer' => ['převodem', 'by transfer'], 'card' => ['kartou', 'by card'],
        'paid' => ['zaplaceno', 'paid'], 'unpaid' => ['nezaplaceno', 'unpaid'], 'restore' => ['obnovit', 'restore'], 'cancel' => ['odhlásit', 'withdraw'],
        'all' => ['všem', 'all'], 'both' => ['upozornění i e-mail', 'notification and e-mail'], 'push' => ['jen upozornění', 'notification only'],
        'csv' => ['CSV', 'CSV'], 'xlsx' => ['Excel', 'Excel'], 'publish' => ['zveřejnění jména', 'publishing name'], 'password' => ['heslem', 'password'], 'link' => ['odkazem z e-mailu', 'e-mail link'],
        'verify' => ['odkazem pro potvrzení účtu', 'account confirmation link'], 'setup' => ['po nastavení hesla', 'after setting the password'], 'reset' => ['po obnově hesla', 'after password reset'],
        'smtp' => ['SMTP', 'SMTP'], 'mail' => ['funkce mail()', 'mail()'], 'log' => ['jen do souboru', 'file only'], 'off' => ['vypnuto', 'off'],
        'auto' => ['automaticky', 'automatically'], 'prep' => ['příprava', 'preparation'], 'reg' => ['přihlášky', 'entries'], 'live' => ['probíhá', 'live'],
        'done' => ['proběhl', 'finished'], 'archive' => ['archiv', 'archive'], 'M' => ['muž', 'male'], 'F' => ['žena', 'female'], 'cs' => ['čeština', 'Czech'], 'en' => ['angličtina', 'English'],
    ];

    /** Klíče, které nikdy nezobrazovat (interní ID, technické údaje). */
    private const SKIP = ['b', 'person', 'key', 'starts', 'start_ids', 'groups', 'waves', 'race_id', 'id', 'members_ids'];

    /** Klíče, které u starších záznamů znamenají změnu [staré, nové]. */
    private const DIFF_KEYS = ['value', 'seed', 'events@entry.racer_events', 'email@racer.email'];

    private static function en(?string $lang = null): bool { return ($lang ?? I18n::lang()) === 'en'; }

    public static function label(string $action, ?string $lang = null): string
    {
        $a = self::ACTIONS[$action] ?? null;
        return $a ? $a[self::en($lang) ? 1 : 0] : $action;
    }

    private static function field(string $k, bool $en): string
    {
        return isset(self::FIELDS[$k]) ? self::FIELDS[$k][$en ? 1 : 0] : $k;
    }

    private static function isUlid(mixed $v): bool { return is_string($v) && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $v) === 1; }

    private static function val(string $k, mixed $v, bool $en): string
    {
        if ($v === null || $v === '' || $v === []) return '–';
        if (is_bool($v) || (in_array($k, ['active', 'paid', 'ok', 'on', 'external', 'hidden', 'main', 'reg_online', 'force', 'restored', 'claim', 'consent_publish', 'consent_photo', 'backup_auto', 'cron_lazy'], true) && ($v === 0 || $v === 1)))
            return $v ? ($en ? 'yes' : 'ano') : ($en ? 'no' : 'ne');
        if ($k === 'size' && is_int($v)) return $v >= 1048576 ? round($v / 1048576, 1) . ' MB' : max(1, (int)round($v / 1024)) . ' kB';
        if ($k === 'fees') return $en ? 'edited' : 'upraven';
        if (is_array($v)) {
            if (array_is_list($v) && !array_filter($v, fn($x) => is_array($x))) {
                $v = array_filter($v, fn($x) => !self::isUlid($x));
                return $v ? implode(', ', array_map(fn($x) => self::val($k, $x, $en), $v)) : '–';
            }
            return $en ? 'edited' : 'upraveno';
        }
        if (self::isUlid($v)) return '';
        $s = (string)$v;
        if (isset(self::VALS[$s]) && !in_array($k, ['name', 'title', 'text', 'club', 'label', 'note', 'answer', 'who', 'email', 'vs', 'from', 'host', 'user', 'series', 'category'], true)) return self::VALS[$s][$en ? 1 : 0];
        if ($k === 'field' && isset(self::FIELDS[$s])) return self::FIELDS[$s][$en ? 1 : 0];
        if ($k === 'fields' || $k === 'set') return self::field($s, $en);
        if (in_array($k, ['date_from', 'date_to'], true) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) return (int)$m[3] . '. ' . (int)$m[2] . '. ' . $m[1];
        if ($k === 'reg_until' && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2}))?/', $s, $m)) return (int)$m[3] . '. ' . (int)$m[2] . '. ' . $m[1] . (isset($m[4]) ? ' ' . $m[4] : '');
        return mb_strlen($s) > 90 ? mb_substr($s, 0, 80) . '…' : $s;
    }

    private static function change(string $k, mixed $old, mixed $new, bool $en): string
    {
        $l = self::field($k, $en);
        if ($k === 'fees' || $k === 'password') return $l . ($en ? ' changed' : ' změněno');
        $o = self::val($k, $old, $en); $n = self::val($k, $new, $en);
        return $old === null || $old === '' ? "$l: $n" : "$l: $o → $n";
    }

    /** Podrobnosti záznamu jedním řádkem. */
    public static function detail(string $action, mixed $data, ?string $lang = null, array $names = []): string
    {
        if (!is_array($data) || !$data) return '';
        $en = self::en($lang);
        $out = [];
        foreach ($data as $k => $v) {
            $k = (string)$k;
            if (in_array($k, self::SKIP, true)) continue;
            if ($k === 'changes' && is_array($v)) {
                foreach ($v as $f => $pair) if (is_array($pair) && count($pair) === 2) $out[] = self::change((string)$f, $pair[0], $pair[1], $en);
                continue;
            }
            if ($k === 'users' && is_array($v)) {   // pořadatelé: id → jména
                $out[] = self::field('users', $en) . ': ' . (($n = array_values(array_filter(array_map(fn($id) => $names[$id] ?? null, $v)))) ? implode(', ', $n) : ($v ? count($v) : '–'));
                continue;
            }
            if (is_array($v) && count($v) === 2 && array_is_list($v) && (in_array($k, self::DIFF_KEYS, true) || in_array("$k@$action", self::DIFF_KEYS, true))) {
                $f = $k === 'value' && isset($data['field']) ? (string)$data['field'] : $k;
                $out[] = self::change($f, $v[0], $v[1], $en);
                continue;
            }
            if ($k === 'field' && array_key_exists('value', $data)) continue;   // vypíše se u hodnoty
            if ($k === 'value' && isset($data['kind'])) { $out[] = self::val('kind', $data['kind'], $en) . ': ' . self::val('on', (bool)$v, $en); continue; }
            if ($k === 'kind' && array_key_exists('value', $data)) continue;
            if (self::isUlid($v) || (is_array($v) && !array_is_list($v) && !in_array($k, ['fees'], true) && $k !== 'stats')) continue;
            if (is_array($v) && $v && array_is_list($v) && is_array($v[0] ?? null)) continue;
            if ($k === 'warnings' && !$v) continue;
            if ($k === 'account' && is_bool($v)) { if ($v) $out[] = $en ? 'from athlete account' : 'z účtu závodníka'; continue; }
            $s = self::val($k, $v, $en);
            if ($s === '') continue;
            $out[] = self::field($k, $en) . ': ' . $s;
        }
        return implode(' · ', array_filter($out));
    }

    /** Jméno aktéra: uživatel, PIN časomíry, účet závodníka, odkaz klubu, systém. */
    public static function actor(string $actor, ?string $user, ?string $pin, ?string $racer, ?string $link, ?string $lang = null): string
    {
        $en = self::en($lang);
        if ($user !== null && $user !== '') return $user;
        if ($pin !== null && $pin !== '') return 'PIN ' . $pin;
        if ($racer !== null && $racer !== '') return ($en ? 'athlete ' : 'závodník ') . $racer;
        if ($link !== null && $link !== '') return ($en ? 'club link ' : 'odkaz klubu ') . $link;
        if ($actor === 'sys' || $actor === '') return $en ? 'system (scheduled task)' : 'systém (plánovaná úloha)';
        if (str_starts_with($actor, 'u:')) return $en ? 'deleted user' : 'smazaný uživatel';
        if (str_starts_with($actor, 'p:')) return $en ? 'deleted PIN' : 'smazaný PIN';
        if (str_starts_with($actor, 'r:')) return $en ? 'athlete account' : 'účet závodníka';
        return $actor;
    }

    /**
     * Záznamy s textem: SQL s připojenými jmény aktérů, závodů a toho, koho se záznam týká (přihláška, osoba, uživatel, klub, seriál).
     * @param string[] $where podmínky nad tabulkou a
     */
    public static function rows(array $where, array $params, int $limit, ?string $lang = null): array
    {
        $rows = Db::all("SELECT a.*, u.name AS u_name, pn.label AS pin_label, ra.email AS r_email, cl.club AS l_club, r.name AS race_name,
                e.seq AS e_seq, ep.first_name AS e_first, ep.last_name AS e_last, p.first_name AS p_first, p.last_name AS p_last,
                tu.name AS t_user, tc.name AS t_club, ts.name AS t_series, tt.name AS t_team
            FROM audit a
            LEFT JOIN users u ON a.actor = 'u:' || u.id LEFT JOIN pins pn ON a.actor = 'p:' || pn.id
            LEFT JOIN racer_accounts ra ON a.actor = 'r:' || ra.id LEFT JOIN club_links cl ON a.actor = 'l:' || cl.id
            LEFT JOIN races r ON r.id = a.race_id
            LEFT JOIN entries e ON e.id = a.target LEFT JOIN persons ep ON ep.id = e.person_id
            LEFT JOIN persons p ON p.id = a.target LEFT JOIN users tu ON tu.id = a.target LEFT JOIN clubs tc ON tc.id = a.target
            LEFT JOIN series ts ON ts.id = a.target LEFT JOIN teams tt ON tt.id = a.target"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY a.id DESC LIMIT ' . $limit, $params);
        $uids = [];
        foreach ($rows as $r) if ($r['action'] === 'race.access' && $r['data']) foreach ((array)(json_decode($r['data'], true)['users'] ?? []) as $id) $uids[$id] = true;
        $names = $uids ? array_column(Db::all('SELECT id, name FROM users WHERE id IN (' . implode(',', array_fill(0, count($uids), '?')) . ')', array_keys($uids)), 'name', 'id') : [];
        $out = [];
        foreach ($rows as $r) {
            $data = $r['data'] === null ? null : json_decode($r['data'], true);
            $subject = $r['e_seq'] !== null ? '#' . $r['e_seq'] . ' ' . trim($r['e_last'] . ' ' . $r['e_first'])
                : ($r['p_last'] !== null ? trim($r['p_last'] . ' ' . $r['p_first']) : ($r['t_user'] ?? $r['t_club'] ?? $r['t_series'] ?? $r['t_team'] ?? ''));
            if ($subject === '' && is_array($data) && isset($data['who']) && is_string($data['who'])) $subject = $data['who'];
            if (in_array($r['action'], ['login', 'user.me', 'user.password'], true)) $subject = '';   // týká se aktéra samotného
            $out[] = ['id' => $r['id'], 'at' => (int)$r['at'], 'actor' => $r['actor'], 'actor_name' => self::actor((string)$r['actor'], $r['u_name'], $r['pin_label'], $r['r_email'], $r['l_club'], $lang),
                'race_id' => $r['race_id'], 'race_name' => (string)($r['race_name'] ?? ''), 'action' => $r['action'], 'label' => self::label($r['action'], $lang),
                'subject' => (string)$subject, 'text' => self::detail($r['action'], is_array($data) ? array_diff_key($data, $subject !== '' ? ['who' => 1] : []) : $data, $lang, $names),
                'target' => $r['target'], 'data' => $data];
        }
        return $out;
    }

    /** Podmínka pro skupinu akcí (filtr). */
    public static function groupWhere(string $group, array &$params): ?string
    {
        $g = self::GROUPS[$group] ?? null;
        if (!$g) return null;
        $or = [];
        foreach ($g[2] as $p) {
            if (str_ends_with($p, '.')) { $or[] = 'a.action LIKE ?'; $params[] = $p . '%'; }
            else { $or[] = 'a.action = ?'; $params[] = $p; }
        }
        return '(' . implode(' OR ', $or) . ')';
    }

    /** Změněná pole: [pole => [staré, nové]] jen pro rozdílné hodnoty. */
    public static function diff(array $before, array $after, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $o = $before[$k] ?? null; $n = $after[$k] ?? null;
            if (is_array($o) && is_array($n)) { $a = $o; $b = $n; sort($a); sort($b); if ($a === $b) continue; }
            elseif ((string)json_encode($o) === (string)json_encode($n) || ((is_scalar($o) || $o === null) && (is_scalar($n) || $n === null) && (string)$o === (string)$n)) continue;
            $out[$k] = [$o, $n];
        }
        return $out;
    }
}
