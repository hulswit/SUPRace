/** Vlajky států (2.8.0, jako 0.21): aplikace vede třípísmenné kódy ve stylu olympijských zkratek (CZE, GER, NED, SUI…),
 *  obrázky vlajek (flag-icons, MIT, přibalené v assets/flags – fungují i offline) mají kódy ISO 3166-1 alpha-2. Neznámý kód → text kódu. */
const IOC: Record<string, string> = {CZE:"cz",SVK:"sk",GER:"de",AUT:"at",POL:"pl",HUN:"hu",GBR:"gb",USA:"us",FRA:"fr",ITA:"it",ESP:"es",NED:"nl",BEL:"be",SUI:"ch",UKR:"ua",SLO:"si",CRO:"hr",DEN:"dk",SWE:"se",NOR:"no",FIN:"fi",POR:"pt",IRL:"ie",LTU:"lt",LAT:"lv",EST:"ee",ROU:"ro",BUL:"bg",SRB:"rs",GRE:"gr",TUR:"tr",RUS:"ru",BLR:"by",CAN:"ca",AUS:"au",NZL:"nz",RSA:"za",BRA:"br",ARG:"ar",MEX:"mx",JPN:"jp",CHN:"cn",KOR:"kr",ISR:"il",LUX:"lu",MLT:"mt",CYP:"cy",ISL:"is",MON:"mc",LIE:"li",BIH:"ba",MNE:"me",MKD:"mk",ALB:"al",MDA:"md",GEO:"ge",ARM:"am",AZE:"az",KAZ:"kz",IND:"in",THA:"th",INA:"id",PHI:"ph",MAS:"my",SGP:"sg",VIE:"vn",EGY:"eg",MAR:"ma",TUN:"tn",CHI:"cl",COL:"co",PER:"pe",VEN:"ve",URU:"uy",CRC:"cr",PUR:"pr",AND:"ad",SMR:"sm",KOS:"xk",HKG:"hk",TPE:"tw",UAE:"ae",QAT:"qa",KSA:"sa",IRI:"ir",DOM:"do",CUB:"cu",JAM:"jm",PAN:"pa",ECU:"ec",BOL:"bo",PAR:"py",UZB:"uz",MGL:"mn",KEN:"ke",NGR:"ng",SEN:"sn",MRI:"mu",FIJ:"fj",TAH:"pf",NCL:"nc",GUM:"gu",TTO:"tt",BAR:"bb",BAH:"bs",ARU:"aw",CAY:"ky",IVB:"vg",BER:"bm",ALG:"dz",LBN:"lb",JOR:"jo",KUW:"kw"};
const base = () => 'assets/';
export function iso2(code: string | null | undefined): string { return IOC[(code ?? '').toUpperCase()] ?? ''; }
export function Flag({ code, title }: { code: string | null | undefined; title?: string }) {
  if (!code) return null;
  const i = iso2(code);
  if (!i) return <span class="flagtxt" title={title ?? code}>{code}</span>;
  return <img class="flag" src={`${base()}flags/${i}.svg`} alt={code} title={title ?? code} loading="lazy" width={20} height={15} />;
}
