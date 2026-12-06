import { useEffect, useState } from 'react';
import { api } from '../api';
import Ikon from '../components/Ikon';
import Pesan from '../components/Pesan';
import { FormSkel } from '../components/Skeleton';

/* Pengaturan nama & NIP penandatangan per periode (nomor surat, TTD, dan stempel dikosongkan untuk Sekpim). */
export default function Penandatangan() {
  const [penandatangan, setPenandatangan] = useState({ nama_penandatangan: '', nip_penandatangan: '', nomor_surat: '' });
  const [error, setError] = useState({});
  const [pesan, setPesan] = useState({ jenis: '', teks: '' });
  const [proses, setProses] = useState(false);
  const [data, setData] = useState(null);
  const [errorMuat, setErrorMuat] = useState('');

  useEffect(() => { api.get('/sertifikat/penandatangan').then(setData).catch((e) => setErrorMuat(e.message)); }, []);

  useEffect(() => {
    if (!data) return;
    setPenandatangan({
      nama_penandatangan: data.nama_penandatangan ?? '',
      nip_penandatangan: data.nip_penandatangan ?? '',
      nomor_surat: data.nomor_surat ?? '',
    });
  }, [data]);

  async function simpan(e) {
    e.preventDefault();
    const err = {};
    if (!penandatangan.nama_penandatangan.trim()) err.nama_penandatangan = 'Nama penandatangan wajib diisi.';
    if (!penandatangan.nip_penandatangan.trim()) err.nip_penandatangan = 'NIP penandatangan wajib diisi.';
    if (Object.keys(err).length) {
      setError(err);
      setPesan({ jenis: 'error', teks: Object.values(err)[0] });
      return;
    }

    setProses(true);
    try {
      const r = await api.post('/sertifikat/penandatangan', { ...penandatangan, periode: data.id_periode });
      setData(r);
      setPesan({ jenis: 'sukses', teks: r.message });
      setError({});
    } catch (errApi) {
      setError(errApi.errors ?? {});
      setPesan({ jenis: 'error', teks: Object.values(errApi.errors ?? {})[0]?.[0] ?? errApi.message });
    } finally {
      setProses(false);
    }
  }

  if (!data && !errorMuat) return <FormSkel bidang={3} />;

  return (
    <>
      <Pesan jenis={pesan.jenis || 'error'} onTutup={() => setPesan({ jenis: '', teks: '' })}>{pesan.teks || errorMuat}</Pesan>

      <form className="kartu form-lebar" onSubmit={simpan} noValidate>
        <div className="kepala-kartu" style={{ marginBottom: 0 }}>
          <div>
            <h2>Data penandatangan sertifikat</h2>
            <p className="redup kecil">Nama dan NIP penandatangan akan tampil di bawah kolom TTD dan stempel pada seluruh sertifikat periode {data?.periode}.</p>
          </div>
          {data?.nama_penandatangan && data?.nip_penandatangan && <span className="lencana lencana-hijau">Tersimpan</span>}
        </div>

        <fieldset className="bagian-form">
          <legend>Nomor surat</legend>
          <label className="bidang">
            <span>Nomor surat</span>
            <input
              value={penandatangan.nomor_surat}
              maxLength={100}
              placeholder="Contoh: 641/AKD09/TUKS/2026"
              onChange={(e) => setPenandatangan((p) => ({ ...p, nomor_surat: e.target.value }))}
              aria-invalid={Boolean(error.nomor_surat)}
            />
            {error.nomor_surat ? <small className="error">{error.nomor_surat}</small> : <small className="petunjuk">Isi jika nomor surat sudah diperoleh dari Sekpim; kosongkan bila nomor surat diisi langsung oleh Sekpim.</small>}
          </label>
        </fieldset>
        <fieldset className="bagian-form">
          <legend>Penandatangan</legend>
          <div className="baris-penandatangan">
            <label className="bidang">
              <span>Nama penandatangan <i className="wajib" aria-hidden="true">*</i></span>
              <input value={penandatangan.nama_penandatangan} maxLength={100} placeholder="Contoh: DR. MOHAMMAD YANUAR HARIYAWAN, S.T., M.T."
                onChange={(e) => setPenandatangan((p) => ({ ...p, nama_penandatangan: e.target.value }))} aria-invalid={Boolean(error.nama_penandatangan)} />
              {error.nama_penandatangan ? <small className="error">{error.nama_penandatangan}</small> : <small className="petunjuk">Beserta gelar, tampil di bawah ruang tanda tangan.</small>}
            </label>
            <label className="bidang">
              <span>NIP penandatangan <i className="wajib" aria-hidden="true">*</i></span>
              <input value={penandatangan.nip_penandatangan} maxLength={30} placeholder="Contoh: 25760006"
                onChange={(e) => setPenandatangan((p) => ({ ...p, nip_penandatangan: e.target.value }))} aria-invalid={Boolean(error.nip_penandatangan)} />
              {error.nip_penandatangan ? <small className="error">{error.nip_penandatangan}</small> : <small className="petunjuk">Maksimal 30 karakter.</small>}
            </label>
          </div>
        </fieldset>

        <p className="catatan-info">
          <Ikon nama="info" ukuran={16} />
          Nama dan NIP yang disimpan akan otomatis dicantumkan di bawah area tanda tangan dan stempel pada sertifikat periode berjalan.
        </p>

        <div className="aksi aksi-garis">
          <button className="tombol tombol-utama" disabled={proses || !data}>{proses ? 'Menyimpan…' : 'Simpan penandatangan'}</button>
        </div>
      </form>
    </>
  );
}
