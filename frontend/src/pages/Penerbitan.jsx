import { useEffect, useRef, useState } from 'react';
import { api } from '../api';
import { useDaftar } from '../hooks';
import Halaman from '../components/Halaman';
import Dialog from '../components/Dialog';
import PratinjauPdf from '../components/PratinjauPdf';
import Ikon from '../components/Ikon';
import ThUrut from '../components/ThUrut';
import KotakCari from '../components/KotakCari';
import Pesan from '../components/Pesan';
import { BarisSkel, Skel } from '../components/Skeleton';

const PENILAIAN = { belum: ['Belum dinilai', ''], draft: ['Draft', 'lencana-kuning'], terkirim: ['Terkirim', 'lencana-hijau'] };
const STATUS = {
  final: ['Terbit', { sertifikat: 'final' }],
  belum: ['Belum terbit', { sertifikat: 'belum' }],
};
const SYARAT = [
  ['penilaian_terkirim', 'Penilaian asisten terkirim'],
  ['penandatangan', 'Nama & NIP penandatangan terisi (opsional)'],
];
const FORMAT_UNDUH = [
  ['pptx', 'PPT (.pptx) — Editable'],
  ['docx', 'Word (.docx) — Editable'],
  ['pdf', 'PDF (.pdf)'],
  ['png', 'PNG (.png)'],
  ['jpg', 'JPG (.jpg)'],
  ['jpeg', 'JPEG (.jpeg)'],
];

/* US12 Penerbitan, Unduh Sertifikat Kosongan, & Unggah Distribusi Sertifikat Final dari Sekpim. */
export default function Penerbitan() {
  const [status, setStatus] = useState('');
  const [penilaian, setPenilaian] = useState('');
  const [filterUnduh, setFilterUnduh] = useState('');
  const [ddTerbuka, setDdTerbuka] = useState(false);
  const [ddSub, setDdSub] = useState('');
  const [formatSemua, setFormatSemua] = useState('pptx');
  const ddRef = useRef(null);

  useEffect(() => {
    const tutup = (e) => {
      if (ddRef.current && !ddRef.current.contains(e.target)) {
        setDdTerbuka(false);
        setDdSub('');
      }
    };
    document.addEventListener('mousedown', tutup);
    return () => document.removeEventListener('mousedown', tutup);
  }, []);
  const [formatBaris, setFormatBaris] = useState({});
  const [pesan, setPesan] = useState({ jenis: '', teks: '' });
  const [proses, setProses] = useState('');
  const [barisTarget, setBarisTarget] = useState(null);
  const [pratinjau, setPratinjau] = useState(null);
  const inputMassal = useRef(null);
  const inputSatuan = useRef(null);

  const filterTabel = {
    ...(STATUS[status]?.[1] ?? {}),
    ...(penilaian && { penilaian }),
    ...(filterUnduh.startsWith('prodi:') && { prodi: filterUnduh.slice(6) }),
    ...(filterUnduh.startsWith('praktikum:') && { id_praktikum: filterUnduh.slice(10) }),
  };
  const { data, error, muat, cari, paging, urut } = useDaftar('/sertifikat/penerbitan', filterTabel, 5);
  const syarat = data?.syarat;

  async function unduhSatu(b) {
    const kunci = `${b.id_kelas}-${b.id_asisten}`;
    const fmt = formatBaris[kunci] ?? 'pptx';
    setProses(`unduh-${kunci}`);
    setPesan({ jenis: '', teks: '' });
    try {
      await api.unduh(`/sertifikat/unduh-tautan/${b.id_kelas}/${b.id_asisten}?format=${fmt}`);
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses('');
    }
  }

  async function unduhSemua() {
    setProses('semua');
    setPesan({ jenis: '', teks: '' });
    try {
      const qs = new URLSearchParams({ format: formatSemua });
      if (filterUnduh.startsWith('prodi:')) qs.set('prodi', filterUnduh.slice(6));
      if (filterUnduh.startsWith('praktikum:')) qs.set('id_praktikum', filterUnduh.slice(10));
      await api.unduh(`/sertifikat/unduh-semua-tautan?${qs.toString()}`);
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses('');
    }
  }

  async function unggahMassal(files) {
    if (!files?.length) return;
    setProses('massal');
    setPesan({ jenis: '', teks: '' });
    try {
      const daftar = Array.from(files);
      const semuaBerhasil = [];
      const semuaGagal = [];

      // Kirim per batch kecil (maks 2 file per permintaan) agar tidak melebihi batas post_max_size PHP
      for (let i = 0; i < daftar.length; i += 2) {
        const fd = new FormData();
        daftar.slice(i, i + 2).forEach((f) => fd.append('berkas[]', f));
        const r = await api.post('/sertifikat/final-massal', fd);
        semuaBerhasil.push(...(r.berhasil ?? []));
        semuaGagal.push(...(r.gagal ?? []));
      }

      if (semuaBerhasil.length > 0 && semuaGagal.length === 0) {
        setPesan({ jenis: 'sukses', teks: `${semuaBerhasil.length} sertifikat final berhasil didistribusikan ke asisten.` });
      } else if (semuaBerhasil.length > 0) {
        const contohGagal = semuaGagal.slice(0, 3).map((x) => x.nama_file).join(', ');
        const sisa = semuaGagal.length > 3 ? ` (+${semuaGagal.length - 3} lainnya)` : '';
        setPesan({
          jenis: 'info',
          teks: `${semuaBerhasil.length} sertifikat berhasil didistribusikan, ${semuaGagal.length} berkas tidak cocok (${contohGagal}${sisa}).`,
        });
      } else {
        setPesan({ jenis: 'error', teks: 'Tidak ada sertifikat yang cocok dengan data penilaian terkirim.' });
      }
      muat();
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses('');
    }
  }

  async function unggahSatuan(file) {
    if (!file || !barisTarget) return;
    const b = barisTarget;
    const kunci = `${b.id_kelas}-${b.id_asisten}`;
    setProses(`final-${kunci}`);
    setPesan({ jenis: '', teks: '' });
    try {
      const fd = new FormData();
      fd.append('berkas', file);
      const r = await api.post(`/sertifikat/final/${b.id_kelas}/${b.id_asisten}`, fd);
      setPesan({ jenis: 'sukses', teks: r.message });
      muat();
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses('');
      setBarisTarget(null);
    }
  }

  async function bukaPreview(b) {
    setProses(`preview-${b.id_sertifikat}`);
    setPesan({ jenis: '', teks: '' });
    try {
      const r = await api.get(`/sertifikat/${b.id_sertifikat}/pratinjau`);
      let pdfBytes = null;
      let imgSrc = null;
      if (r.format === 'PDF' && r.data_base64) {
        const bin = atob(r.data_base64);
        pdfBytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) pdfBytes[i] = bin.charCodeAt(i);
      } else if (['PNG', 'JPG', 'JPEG'].includes(r.format) && r.data_base64) {
        imgSrc = `data:${r.mime};base64,${r.data_base64}`;
      }
      setPratinjau({ ...r, pdfBytes, imgSrc, baris: b });
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    } finally {
      setProses('');
    }
  }

  function tutupPreview() {
    setPratinjau(null);
  }

  async function unduhDariPreview() {
    if (!pratinjau) return;
    try {
      await api.unduh(`/sertifikat/${pratinjau.baris.id_sertifikat}/tautan?unduh=1`);
    } catch (err) {
      setPesan({ jenis: 'error', teks: err.message });
    }
  }

  return (
    <>
      <Pesan jenis="error">{error}</Pesan>
      <Pesan jenis={pesan.jenis || 'info'} onTutup={() => setPesan({ jenis: '', teks: '' })}>{pesan.teks}</Pesan>

      <div className="dua-kolom dua-kolom-sejajar">
        <section className="kartu">
          <div className="kepala-kartu" style={{ marginBottom: 0 }}>
            <div>
              <h2>Kesiapan sertifikat kosongan</h2>
              <p className="redup kecil">Sertifikat kosongan diunduh tanpa nomor surat, TTD, dan stempel untuk diajukan ke Sekpim.</p>
            </div>
            {syarat && <span className={`lencana ${syarat.lengkap ? 'lencana-hijau' : 'lencana-kuning'}`}>{syarat.lengkap ? 'Siap diunduh' : 'Belum siap'}</span>}
          </div>
          <ul className="syarat">
            {SYARAT.map(([k, label]) => (
              <li key={k}>{syarat ? <span className={`centang ${syarat[k] ? '' : 'belum'}`}><Ikon nama={syarat[k] ? 'centang' : 'info'} ukuran={12} /></span> : <Skel l={20} t={20} bulat />}{label}</li>
            ))}
          </ul>
        </section>

        <section className="kartu">
          <div className="kepala-kartu" style={{ marginBottom: 0 }}>
            <div>
              <h2>Unggah &amp; distribusi sertifikat final</h2>
              <p className="redup kecil">Unggah sertifikat resmi dari Sekpim (1 PDF multi-halaman, banyak berkas sekaligus, atau arsip <code>.zip</code>) untuk distribusi otomatis ke akun asisten.</p>
            </div>
          </div>
          <input ref={inputMassal} type="file" multiple accept=".pdf,.png,.jpg,.jpeg,.pptx,.docx,.zip" hidden
            onChange={(e) => { unggahMassal(e.target.files); e.target.value = ''; }} />
          <input ref={inputSatuan} type="file" accept=".pdf,.png,.jpg,.jpeg,.pptx,.docx" hidden
            onChange={(e) => { unggahSatuan(e.target.files?.[0]); e.target.value = ''; }} />
          <div style={{ display: 'flex', gap: 12, alignItems: 'center', flexWrap: 'wrap' }}>
            <button type="button" className="tombol tombol-utama" disabled={!syarat?.penilaian_terkirim || proses !== ''} onClick={() => inputMassal.current.click()}>
              <Ikon nama="unggah" />{proses === 'massal' ? 'Mendistribusikan…' : 'Unggah & distribusikan massal'}
            </button>
            <span className="redup kecil">PDF, PNG, JPG, PPTX, DOCX, atau ZIP</span>
          </div>
        </section>
      </div>

      <section className="kartu">
        <div className="kepala-kartu">
          <div>
            <h2>Daftar asisten</h2>
            <p className="redup kecil">Sertifikat hanya diterbitkan setelah berkas final (bernomor surat, TTD, dan stempel dari Sekpim) diunggah.</p>
          </div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
            <div className="dd-ganda" ref={ddRef}>
              <button type="button" className="dd-pemicu" aria-expanded={ddTerbuka} onClick={() => { setDdTerbuka((v) => !v); setDdSub(''); }}>
                <span>
                  {filterUnduh.startsWith('prodi:')
                    ? `Prodi: ${filterUnduh.slice(6)}`
                    : filterUnduh.startsWith('praktikum:')
                      ? (data?.praktikum_opsi?.find((p) => String(p.id) === filterUnduh.slice(10))?.nama ?? 'Praktikum')
                      : 'Semua prodi & praktikum'}
                </span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><path d="m6 9 6 6 6-6" /></svg>
              </button>
              {ddTerbuka && (
                <div className="dd-menu" role="menu">
                  <button type="button" className={`dd-item ${filterUnduh === '' ? 'aktif' : ''}`}
                    onClick={() => { setFilterUnduh(''); setDdTerbuka(false); setDdSub(''); }}>
                    Semua prodi &amp; praktikum
                  </button>
                  <div className="dd-item" style={{ padding: 0 }} onMouseEnter={() => setDdSub('prodi')}>
                    <button type="button" className={`dd-item ${ddSub === 'prodi' || filterUnduh.startsWith('prodi:') ? 'aktif' : ''}`}
                      onClick={() => setDdSub((s) => (s === 'prodi' ? '' : 'prodi'))}>
                      <span>Program Studi</span>
                      <span>▸</span>
                    </button>
                    {ddSub === 'prodi' && (
                      <div className="dd-sub">
                        {(data?.prodi_opsi ?? []).map((p) => (
                          <button key={p} type="button" className={`dd-item ${filterUnduh === `prodi:${p}` ? 'aktif' : ''}`}
                            onClick={() => { setFilterUnduh(`prodi:${p}`); setDdTerbuka(false); setDdSub(''); }}>
                            {p}
                          </button>
                        ))}
                      </div>
                    )}
                  </div>
                  <div className="dd-item" style={{ padding: 0 }} onMouseEnter={() => setDdSub('praktikum')}>
                    <button type="button" className={`dd-item ${ddSub === 'praktikum' || filterUnduh.startsWith('praktikum:') ? 'aktif' : ''}`}
                      onClick={() => setDdSub((s) => (s === 'praktikum' ? '' : 'praktikum'))}>
                      <span>Praktikum</span>
                      <span>▸</span>
                    </button>
                    {ddSub === 'praktikum' && (
                      <div className="dd-sub">
                        {(data?.praktikum_opsi ?? []).map((p) => (
                          <button key={p.id} type="button" className={`dd-item ${filterUnduh === `praktikum:${p.id}` ? 'aktif' : ''}`}
                            onClick={() => { setFilterUnduh(`praktikum:${p.id}`); setDdTerbuka(false); setDdSub(''); }}>
                            {p.nama}
                          </button>
                        ))}
                      </div>
                    )}
                  </div>
                </div>
              )}
            </div>
            <div className="grup-unduh">
              <select aria-label="Format unduh semua" className="pilih-format" value={formatSemua} onChange={(e) => setFormatSemua(e.target.value)}>
                {FORMAT_UNDUH.map(([k, label]) => (
                  <option key={k} value={k}>
                    {['png', 'jpg', 'jpeg'].includes(k) ? `${k.toUpperCase()} (.zip semua)` : label}
                  </option>
                ))}
              </select>
              <button type="button" className="tombol tombol-utama" disabled={!syarat?.penilaian_terkirim || proses !== ''} onClick={unduhSemua}>
                <Ikon nama="unduh" />{proses === 'semua' ? 'Menyiapkan…' : 'Unduh semua'}
              </button>
            </div>
          </div>
        </div>

        <div className="alat-tabel">
          <KotakCari {...cari} placeholder="Cari NIM atau nama asisten…" />
          <label className="bidang">
            <span>Status penilaian</span>
            <select value={penilaian} onChange={(e) => setPenilaian(e.target.value)}>
              <option value="">Semua status</option>
              {Object.entries(PENILAIAN).map(([k, [label]]) => <option key={k} value={k}>{label}</option>)}
            </select>
          </label>
          <label className="bidang">
            <span>Status sertifikat</span>
            <select value={status} onChange={(e) => setStatus(e.target.value)}>
              <option value="">Semua status</option>
              {Object.entries(STATUS).map(([k, [label]]) => <option key={k} value={k}>{label}</option>)}
            </select>
          </label>
        </div>

        <div className="tabel-bungkus">
          <table className="tabel tabel-penerbitan">
            <thead>
              <tr>
                <th style={{ width: 52 }}>No</th>
                <ThUrut k="nim" {...urut} style={{ width: 112 }}>NIM</ThUrut>
                <ThUrut k="nama" {...urut}>Nama asisten</ThUrut>
                <ThUrut k="praktikum" {...urut} style={{ width: 190 }}>Praktikum</ThUrut>
                <ThUrut k="prodi" {...urut} style={{ width: 145 }}>Prodi</ThUrut>
                <ThUrut k="penilaian" {...urut} style={{ width: 115 }}>Penilaian</ThUrut>
                <ThUrut k="sertifikat" {...urut} style={{ width: 145 }}>Sertifikat</ThUrut>
                <th style={{ width: 340 }}>Aksi</th>
              </tr>
            </thead>
            <tbody>
              {!data && !error && <BarisSkel kolom={8} />}
              {data?.baris.length === 0 && <tr><td colSpan={8} className="redup">Tidak ada asisten yang cocok pada periode ini.</td></tr>}
              {data?.baris.map((b, i) => {
                const kunci = `${b.id_kelas}-${b.id_asisten}`;
                const fmt = formatBaris[kunci] ?? 'pptx';
                return (
                  <tr key={kunci}>
                    <td className="redup">{data.halaman.dari + i}</td>
                    <td>{b.nim}</td>
                    <td><b>{b.nama}</b></td>
                    <td>{b.praktikum}</td>
                    <td>{b.prodi}</td>
                    <td><span className={`lencana ${PENILAIAN[b.penilaian][1]}`}>{PENILAIAN[b.penilaian][0]}</span></td>
                    <td>
                      <span className={`lencana ${b.final ? 'lencana-hijau' : ''}`}>
                        {b.final ? 'Terbit' : 'Belum terbit'}
                      </span>
                    </td>
                    <td>
                      {b.penilaian === 'terkirim' ? (
                        <div style={{ display: 'flex', gap: 6, alignItems: 'center', whiteSpace: 'nowrap' }}>
                          <div className="grup-unduh-kecil">
                            <select aria-label={`Format ${b.nama}`} className="pilih-format-kecil" value={fmt} onChange={(e) => setFormatBaris((p) => ({ ...p, [kunci]: e.target.value }))}>
                              {FORMAT_UNDUH.map(([k]) => <option key={k} value={k}>{k.toUpperCase()}</option>)}
                            </select>
                            <button type="button" className="tombol tombol-kecil" disabled={proses !== ''} onClick={() => unduhSatu(b)}>
                              {proses === `unduh-${kunci}` ? '…' : 'Unduh'}
                            </button>
                          </div>
                          <button type="button" className="tombol tombol-kecil tombol-utama" disabled={proses !== ''}
                            onClick={() => { setBarisTarget(b); inputSatuan.current.click(); }}>
                            {proses === `final-${kunci}` ? 'Mengunggah…' : b.final ? 'Ganti sertif' : 'Unggah sertif'}
                          </button>
                          {b.final && (
                            <button type="button" className="tombol tombol-kecil tombol-garis" disabled={proses !== ''} onClick={() => bukaPreview(b)}>
                              {proses === `preview-${b.id_sertifikat}` ? 'Memuat…' : 'Preview'}
                            </button>
                          )}
                        </div>
                      ) : <span className="redup">–</span>}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        <Halaman {...paging} />
      </section>

      {pratinjau && (
        <Dialog
          judul={`Preview Sertifikat — ${pratinjau.baris.nama}`}
          kelas="dialog-pratinjau"
          onTutup={tutupPreview}
          aksi={
            <>
              <button type="button" className="tombol tombol-garis" onClick={tutupPreview}>Tutup</button>
              <button type="button" className="tombol tombol-utama" onClick={unduhDariPreview}>
                <Ikon nama="unduh" />Unduh
              </button>
            </>
          }
        >
          {pratinjau.format === 'PDF' ? (
            <PratinjauPdf bytes={pratinjau.pdfBytes} />
          ) : ['PNG', 'JPG', 'JPEG'].includes(pratinjau.format) ? (
            <img src={pratinjau.imgSrc} alt={pratinjau.nama_berkas} style={{ width: '100%', maxHeight: '68vh', objectFit: 'contain', borderRadius: 8, background: '#f5f5f5' }} />
          ) : (
            <p className="redup" style={{ margin: '12px 0' }}>
              Pratinjau langsung tidak tersedia di browser untuk berkas <b>{pratinjau.baris.format_final}</b>. Silakan klik tombol <b>Unduh</b> di bawah untuk membuka berkas.
            </p>
          )}
        </Dialog>
      )}
    </>
  );
}
