<?php
declare(strict_types=1);

namespace Sup\Api;

/** Sdílené TypeScript typy výsledků API (vkládají se do 'ret' a generují do web/shared/api.gen.ts). */
final class Types
{
    public const STATUS = '"prep" | "reg" | "live" | "done" | "archive"';
    public const RACE_ROW = '{ id: string; slug: string; name: string; name_en: string | null; place: string | null; country: string; date_from: string; date_to: string | null; status: ' . self::STATUS . '; external: boolean; entries: number; events: string[] }';
    public const EVENT = '{ id: string; code: string; kind: "heats" | "wave" | "relay"; name: string; name_en: string | null; sort: number; entries: number }';
    public const CATEGORY = '{ id: string; code: string; name: string; name_en: string | null; gender: "M" | "F" | "X" | null; age_min: number | null; age_max: number | null; para: boolean; prone: boolean; group_id: string | null; sort: number }';
    public const GROUP = '{ id: string; name: string; name_en: string | null; color: string; sort: number }';
    public const RACE = '{ id: string; slug: string; name: string; name_en: string | null; place: string | null; country: string; date_from: string; date_to: string | null; status: ' . self::STATUS . '; external: boolean; locked: boolean; settings: Record<string, unknown>; events: ' . self::EVENT . '[]; categories: ' . self::CATEGORY . '[]; groups: ' . self::GROUP . '[]; users: { id: string; name: string }[]; fed_view: boolean; warning?: string }';
    public const PERSON = '{ id: string; first_name: string; last_name: string; gender: "M" | "F" | "X"; birth_year: number | null; nation: string; club_id: string | null; club: string | null; member_no: string | null; email: string | null; phone: string | null; note: string | null; para_class: string | null; consent_publish: boolean; consent_gdpr: boolean; consent_photo: boolean; member: boolean; source: string; created_at: number; updated_at: number; perm_kids?: number | null; perm_open?: number | null; perm_sport?: number | null }';
    public const ENTRY = '{ id: string; race_id: string; person_id: string; bib: number | null; category_id: string | null; group_id: string | null; status: "ok" | "check" | "cancelled"; fee: { amount: number | null; cur: "CZK" | "EUR"; text: string; missing: boolean }; vs_eff: string; paid: boolean; vs: string | null; source: string; note: string | null; consent_publish: boolean; consent_photo: boolean; seq: number; seed: number | null; seed_src: string; pay_method: string; paid_how: string; paid_at: string; discount: string; currency: string; team_name: string; via: string; created_at: number; updated_at: number; events: string[]; perm_no?: number | null; perm_off?: boolean; chip?: string | null; present_at?: number | null; check_why?: string | null; ready_miss?: ("bib" | "paid" | "present")[]; bib_warn?: string; person: ' . self::PERSON . ' }';
    public const CLUB = '{ id: string; name: string; short: string | null; country: string; persons: number; aliases: string[] }';
    public const PERSON_ROW = '{ id: string; first_name: string; last_name: string; gender: "M" | "F" | "X"; birth_year: number | null; nation: string; club: string | null; member_no: string | null; member: boolean; entries: number; ext: number; last_race: string | null; para_class: string; perm: string }';
}
