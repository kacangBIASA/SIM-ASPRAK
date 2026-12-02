import { useEffect, useRef, useState } from 'react';
import { api } from '../api';
import Ikon from '../components/Ikon';
import Pesan from '../components/Pesan';
import { KanvasSkel } from '../components/Skeleton';

const FONT_OPSI = ['Open Sans', 'Archivo Black', 'Great Vibes'];
const ALIGN_OPSI = [['left', 'Kiri'], ['center', 'Tengah'], ['right', 'Kanan']];

function isiVariabel(teks, contoh) {
  if (!teks || !contoh) return teks ?? '';
  return Object.entries(contoh).reduce((acc, [k, v]) => acc.replaceAll(`{${k}}`, v ?? ''), teks);
}

/* Kanvas desain template sertifikat kosongan per periode: geser elemen, ubah gaya, dan unggah latar baru. */
export default function KanvasTemplate() {
  const [data, setData] = useState(null);
  const [elemen, setElemen] = useState([]);
  const [past, setPast] = useState([]);
  const [future, setFuture] = useState([]);
  const [pilihId, setPilihId] = useState('judul');
  const [latarBaru, setLatarBaru] = useState(null);
  const [latarPreview, setLatarPreview] = useState('');
  const [logoBaru, setLogoBaru] = useState(null);
  const [logoPreview, setLogoPreview] = useState('');
  const [pesan, setPesan] = useState({ jenis: '', teks: '' });
  const [proses, setProses] = useState(false);

  const latarRef = useRef(null);
  const kanvasRef = useRef(null);
  const inputLatar = useRef(null);
  const inputLogo = useRef(null);
  const seret = useRef(null);
  const sebelumSeret = useRef(null);
  const [skala, setSkala] = useState(1);

  useEffect(() => {
    api.get('/sertifikat/template').then((r) => {
      setData(r);
      setElemen(Array.isArray(r.elemen) ? r.elemen : []);
      setLatarPreview(r.latar);
      setLogoPreview(r.logo);
    }).catch((e) => setPesan({ jenis: 'error', teks: e.message }));
  }, []);

  const W = data?.halaman?.w ?? 841.89;
  const H = data?.halaman?.h ?? 595.28;

  useEffect(() => {
    const el = latarRef.current;
    if (!el || !data) return undefined;
    const hitung = () => setSkala(Math.min(1, (el.clientWidth - 32) / W));
    hitung();
    const ro = new ResizeObserver(hitung);
    ro.observe(el);
    return () => ro.disconnect();
  }, [data, W]);

  useEffect(() => {
    function onKeyDown(e) {
      const tag = e.target?.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
        e.preventDefault();
        if (e.shiftKey) redo();
        else undo();
      } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') {
        e.preventDefault();
        redo();
      }
    }
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  });

  if (!data) return pesan.teks ? <Pesan jenis="error">{pesan.teks}</Pesan> : <KanvasSkel />;

  const daftarElemen = Array.isArray(elemen) ? elemen : [];
  const terpilih = daftarElemen.find((e) => e.id === pilihId) ?? daftarElemen[0];

  function undo() {
    if (past.length === 0) return;
    const sebelumnya = past[past.length - 1];
    const saatIni = daftarElemen;
    setPast((p) => p.slice(0, -1));
    if (Array.isArray(sebelumnya)) {
      setFuture((f) => [saatIni, ...f].slice(0, 50));
      setElemen(sebelumnya);
    }
  }

  function redo() {
    if (future.length === 0) return;
    const berikutnya = future[0];
    const saatIni = daftarElemen;
    setFuture((f) => f.slice(1));
    if (Array.isArray(berikutnya)) {
      setPast((p) => [...p, saatIni].slice(-50));
      setElemen(berikutnya);
    }
  }

  function ubahElemen(id, patch, catatRiwayat = true) {
    if (catatRiwayat) {
      const saatIni = daftarElemen;
      setPast((p) => [...p, saatIni].slice(-50));
      setFuture([]);
    }
    setElemen((prev) => (Array.isArray(prev) ? prev : []).map((e) => (e.id === id ? { ...e, ...patch } : e)));
  }

  function mulaiSeret(e, el) {
    e.preventDefault();
    e.stopPropagation();
    setPilihId(el.id);
    e.currentTarget.setPointerCapture(e.pointerId);
    sebelumSeret.current = daftarElemen;
    seret.current = { id: el.id, px: e.clientX, py: e.clientY, x: el.x, y: el.y };
  }

  function geser(e) {
    const s = seret.current;
    if (!s) return;
    const rect = kanvasRef.current.getBoundingClientRect();
    const dx = ((e.clientX - s.px) / rect.width) * W;
    const dy = ((e.clientY - s.py) / rect.height) * H;
    ubahElemen(s.id, {
      x: Math.round(Math.max(0, Math.min(W - 20, s.x + dx)) * 10) / 10,
      y: Math.round(Math.max(0, Math.min(H - 10, s.y + dy)) * 10) / 10,
    }, false);
  }

  function selesaiSeret() {
    const snap = sebelumSeret.current;
    if (seret.current && Array.isArray(snap) && JSON.stringify(snap) !== JSON.stringify(daftarElemen)) {
      setPast((p) => [...p, snap].slice(-50));
      setFuture([]);
    }
    seret.current = null;
    sebelumSeret.current = null;
  }

  function pilihLatar(file) {
    if (!file) return;
    if (!['image/png', 'image/jpeg'].includes(file.type)) {
      setPesan({ jenis: 'error', teks: 'Format gambar latar harus PNG atau JPG.' });
      return;
    }
    if (file.size > 4 * 1024 * 1024) {
      setPesan({ jenis: 'error', teks: 'Ukuran gambar latar maksimal 4 MB.' });
      return;
    }
    setLatarBaru(file);
    setLatarPreview(URL.createObjectURL(file));
  }

  function pilihLogo(file) {
    if (!file) return;
    if (!['image/png', 'image/jpeg'].includes(file.type)) {
      setPesan({ jenis: 'error', teks: 'Format gambar logo harus PNG atau JPG.' });
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      setPesan({ jenis: 'error', teks: 'Ukuran gambar logo maksimal 2 MB.' });
      return;
    }
    setLogoBaru(file);
    setLogoPreview(URL.createObjectURL(file));
  }

  async function simpan() {
    setProses(true);
    setPesan({ jenis: '', teks: '' });
    try {
      const fd = new FormData();
      fd.append('periode', data.id_periode);
      fd.append('elemen', JSON.stringify(daftarElemen));
      if (latarBaru) fd.append('latar', latarBaru);
      if (logoBaru) fd.append('logo', logoBaru);
      const r = await api.post('/sertifikat/template', fd);
      setData(r);
      setElemen(Array.isArray(r.elemen) ? r.elemen : []);
      setPast([]);
      setFuture([]);
      setLatarBaru(null);
      setLatarPreview(r.latar);
      setLogoBaru(null);
      setLogoPreview(r.logo);
      setPesan({ jenis: 'sukses', teks: r.message });
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses(false);
    }
  }

  async function resetBawaan(opsi = {}) {
    setProses(true);
    setPesan({ jenis: '', teks: '' });
    try {
      const r = await api.post('/sertifikat/template/reset', { periode: data.id_periode, ...opsi });
      setData(r);
      setElemen(Array.isArray(r.elemen) ? r.elemen : []);
      setPast([]);
      setFuture([]);
      setLatarBaru(null);
      setLatarPreview(r.latar);
      setLogoBaru(null);
      setLogoPreview(r.logo);
      setPesan({ jenis: 'sukses', teks: r.message });
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses(false);
    }
  }

  return (
    <>
      <Pesan jenis={pesan.jenis || 'error'} onTutup={() => setPesan({ jenis: '', teks: '' })}>{pesan.teks}</Pesan>

      <div className="dua-kolom dua-kolom-posisi">
        <section className="kartu">
          <div className="kepala-kartu" style={{ marginBottom: 4 }}>
            <div>
              <h2>Kanvas desain sertifikat ({data.periode})</h2>
              <p className="redup kecil">Klik dan seret elemen pada kanvas untuk mengatur posisi. Template ini dipakai untuk semua format unduhan (PNG, JPG, PDF, PPT, Word).</p>
            </div>
            <div style={{ display: 'flex', gap: 6 }}>
              <button type="button" className="tombol tombol-kecil tombol-garis" disabled={past.length === 0} onClick={undo} title="Undo (Ctrl+Z)">
                ↶ Undo
              </button>
              <button type="button" className="tombol tombol-kecil tombol-garis" disabled={future.length === 0} onClick={redo} title="Redo (Ctrl+Y)">
                ↷ Redo
              </button>
            </div>
          </div>

          <div className="sert-latar" ref={latarRef}>
            <div style={{ width: W * skala, height: H * skala }}>
              <div className="sert-kanvas" ref={kanvasRef} style={{ width: W, height: H, transform: `scale(${skala})`, transformOrigin: 'top left', '--balik': 1 / skala }}>
                <img src={latarPreview} alt="Latar sertifikat" className="sert-t" style={{ left: 0, top: 0, width: W, height: H, pointerEvents: 'none' }} />

                {/* Penanda area kosong TTD & Stempel untuk Sekpim (tidak ikut dicetak) */}
                <div style={{
                  position: 'absolute', left: 295, top: 465, width: 252, height: 45,
                  border: '1px dashed #9aa3b2', borderRadius: 4, display: 'grid', placeItems: 'center',
                  fontSize: 9.5, color: '#64748b', background: 'rgba(255,255,255,0.45)', pointerEvents: 'none',
                }}>
                  Area Kosong TTD &amp; Stempel (Sekpim)
                </div>

                {daftarElemen.map((el) => {
                  if (!el.visible) return null;
                  const aktif = el.id === terpilih?.id;
                  const gayaPilih = {
                    position: 'absolute', left: el.x, top: el.y, width: el.w,
                    cursor: 'grab', outline: aktif ? '1.5px dashed #c8102e' : '1px dashed transparent',
                    outlineOffset: 2, userSelect: 'none', touchAction: 'none',
                  };

                  if (el.type === 'image') {
                    return (
                      <div key={el.id} style={gayaPilih} onPointerDown={(e) => mulaiSeret(e, el)} onPointerMove={geser}
                        onPointerUp={selesaiSeret} onPointerCancel={selesaiSeret}>
                        <img src={logoPreview} alt={el.label} draggable={false} style={{ width: '100%', display: 'block', pointerEvents: 'none' }} />
                      </div>
                    );
                  }

                  if (el.type === 'line') {
                    return (
                      <div key={el.id} style={{ ...gayaPilih, height: Math.max(8, el.h), display: 'flex', alignItems: 'center' }}
                        onPointerDown={(e) => mulaiSeret(e, el)} onPointerMove={geser}
                        onPointerUp={selesaiSeret} onPointerCancel={selesaiSeret}>
                        <div style={{ width: '100%', height: el.h ?? 1.5, background: el.color ?? '#8b0000' }} />
                      </div>
                    );
                  }

                  const teksTampil = isiVariabel(el.text, data.contoh);
                  return (
                    <div key={el.id} onPointerDown={(e) => mulaiSeret(e, el)} onPointerMove={geser}
                      onPointerUp={selesaiSeret} onPointerCancel={selesaiSeret}
                      style={{
                        ...gayaPilih,
                        fontSize: el.fontSize, lineHeight: 1.32,
                        fontFamily: `'${el.fontFamily}', sans-serif`,
                        color: el.color, textAlign: el.align,
                        fontWeight: el.bold ? 700 : 400,
                        whiteSpace: 'pre-line',
                      }}>
                      {teksTampil}
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
        </section>

        <section className="kartu panel-posisi">
          <div>
            <h2>Pengaturan template</h2>
            <p className="redup kecil">Sesuaikan latar dan properti elemen terpilih.</p>
          </div>

          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            <small><b>Latar belakang sertifikat</b></small>
            <input ref={inputLatar} type="file" accept="image/png,image/jpeg" hidden onChange={(e) => { pilihLatar(e.target.files?.[0]); e.target.value = ''; }} />
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <button type="button" className="tombol tombol-kecil tombol-garis" onClick={() => inputLatar.current.click()}>
                <Ikon nama="unggah" />Unggah latar baru
              </button>
              {(data.latar_kustom || latarBaru) && (
                <button type="button" className="tombol tombol-kecil tombol-garis" onClick={() => resetBawaan({ reset_latar: true })} disabled={proses}>
                  Latar bawaan
                </button>
              )}
            </div>
          </div>

          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            <small><b>Logo sertifikat</b></small>
            <input ref={inputLogo} type="file" accept="image/png,image/jpeg" hidden onChange={(e) => { pilihLogo(e.target.files?.[0]); e.target.value = ''; }} />
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <button type="button" className="tombol tombol-kecil tombol-garis" onClick={() => inputLogo.current.click()}>
                <Ikon nama="unggah" />Unggah logo baru
              </button>
              {(data.logo_kustom || logoBaru) && (
                <button type="button" className="tombol tombol-kecil tombol-garis" onClick={() => resetBawaan({ reset_logo: true })} disabled={proses}>
                  Logo bawaan
                </button>
              )}
            </div>
          </div>

          <hr className="garis-pisah" />

          <label className="bidang">
            <span>Pilih elemen</span>
            <select value={terpilih?.id ?? ''} onChange={(e) => setPilihId(e.target.value)}>
              {daftarElemen.map((el) => <option key={el.id} value={el.id}>{el.label}{!el.visible ? ' (Tersembunyi)' : ''}</option>)}
            </select>
          </label>

          {terpilih && (
            <>
              <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: 'pointer' }}>
                <input type="checkbox" checked={Boolean(terpilih.visible)} onChange={(e) => ubahElemen(terpilih.id, { visible: e.target.checked })} />
                Tampilkan elemen ini
              </label>

              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                <label className="bidang">
                  <span>Posisi X (pt)</span>
                  <input type="number" step="1" value={Math.round(terpilih.x)} onChange={(e) => ubahElemen(terpilih.id, { x: Number(e.target.value) })} />
                </label>
                <label className="bidang">
                  <span>Posisi Y (pt)</span>
                  <input type="number" step="1" value={Math.round(terpilih.y)} onChange={(e) => ubahElemen(terpilih.id, { y: Number(e.target.value) })} />
                </label>
              </div>

              <label className="bidang">
                <span>Lebar kotak (pt)</span>
                <input type="number" min="20" max={Math.round(W)} step="2" value={Math.round(terpilih.w)} onChange={(e) => ubahElemen(terpilih.id, { w: Number(e.target.value) })} />
              </label>

              {terpilih.type === 'text' && (
                <>
                  <label className="bidang">
                    <span>Isi teks</span>
                    <textarea rows={2} value={terpilih.text} onChange={(e) => ubahElemen(terpilih.id, { text: e.target.value })} />
                  </label>

                  <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                    <label className="bidang">
                      <span>Ukuran font (pt)</span>
                      <input type="number" min="7" max="72" step="0.5" value={terpilih.fontSize} onChange={(e) => ubahElemen(terpilih.id, { fontSize: Number(e.target.value) })} />
                    </label>
                    <label className="bidang">
                      <span>Warna</span>
                      <input type="color" value={terpilih.color} onChange={(e) => ubahElemen(terpilih.id, { color: e.target.value })} style={{ height: 38, padding: 2 }} />
                    </label>
                  </div>

                  <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                    <label className="bidang">
                      <span>Font</span>
                      <select value={terpilih.fontFamily} onChange={(e) => ubahElemen(terpilih.id, { fontFamily: e.target.value })}>
                        {FONT_OPSI.map((f) => <option key={f} value={f}>{f}</option>)}
                      </select>
                    </label>
                    <label className="bidang">
                      <span>Perataan</span>
                      <select value={terpilih.align} onChange={(e) => ubahElemen(terpilih.id, { align: e.target.value })}>
                        {ALIGN_OPSI.map(([k, lbl]) => <option key={k} value={k}>{lbl}</option>)}
                      </select>
                    </label>
                  </div>

                  <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: 'pointer' }}>
                    <input type="checkbox" checked={Boolean(terpilih.bold)} onChange={(e) => ubahElemen(terpilih.id, { bold: e.target.checked })} />
                    Teks tebal (Bold)
                  </label>
                </>
              )}

              {terpilih.type === 'line' && (
                <label className="bidang">
                  <span>Warna garis</span>
                  <input type="color" value={terpilih.color} onChange={(e) => ubahElemen(terpilih.id, { color: e.target.value })} style={{ height: 38, padding: 2 }} />
                </label>
              )}
            </>
          )}

          <hr className="garis-pisah" />
          <button type="button" className="tombol tombol-utama tombol-penuh" onClick={simpan} disabled={proses}>
            {proses ? 'Menyimpan…' : 'Simpan desain template'}
          </button>
          <button type="button" className="tombol tombol-garis tombol-penuh" onClick={() => resetBawaan({})} disabled={proses}>
            Reset tata letak awal
          </button>
        </section>
      </div>
    </>
  );
}
