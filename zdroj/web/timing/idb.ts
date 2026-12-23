/**
 * IndexedDB pro časomíru: fronta událostí čekajících na odeslání (přežije zavření aplikace i vybitý telefon) a poslední stav závodu
 * (časomíra se otevře i bez signálu). Malý obal bez knihoven.
 */
const DB = 'sup2-timing';
let dbp: Promise<IDBDatabase> | null = null;

function open(): Promise<IDBDatabase> {
  dbp ??= new Promise((ok, ko) => {
    const r = indexedDB.open(DB, 1);
    r.onupgradeneeded = () => {
      const db = r.result;
      if (!db.objectStoreNames.contains('queue')) db.createObjectStore('queue', { keyPath: 'id' });
      if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv');
    };
    r.onsuccess = () => ok(r.result);
    r.onerror = () => ko(r.error);
  });
  return dbp;
}

function tx<T>(store: string, mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T> | void): Promise<T | undefined> {
  return open().then(db => new Promise((ok, ko) => {
    const t = db.transaction(store, mode);
    const s = t.objectStore(store);
    const req = fn(s);
    t.oncomplete = () => ok(req ? req.result : undefined);
    t.onerror = () => ko(t.error);
    t.onabort = () => ko(t.error);
  }));
}

export const kvGet = <T>(k: string) => tx<T>('kv', 'readonly', s => s.get(k) as IDBRequest<T>);
export const kvSet = (k: string, v: unknown) => tx('kv', 'readwrite', s => { s.put(v, k); });
export const qAll = <T>() => tx<T[]>('queue', 'readonly', s => s.getAll() as IDBRequest<T[]>).then(x => x ?? []);
export const qPut = (v: unknown) => tx('queue', 'readwrite', s => { s.put(v); });
export const qDel = (ids: string[]) => tx('queue', 'readwrite', s => { for (const id of ids) s.delete(id); });
