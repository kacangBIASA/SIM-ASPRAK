import { useEffect, useRef, useState } from 'react';
import * as pdfjsLib from 'pdfjs-dist';
import pdfjsWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfjsWorker;

/* Merender berkas PDF ke <canvas> agar selalu tampil di modal tanpa pernah memicu auto-download browser/IDM. */
export default function PratinjauPdf({ bytes }) {
  const wadahRef = useRef(null);
  const [error, setError] = useState('');
  const [memuat, setMemuat] = useState(true);

  useEffect(() => {
    let batal = false;
    let doc = null;

    async function render() {
      setMemuat(true);
      setError('');
      try {
        const salinan = bytes.slice(0);
        doc = await pdfjsLib.getDocument({ data: salinan }).promise;
        if (batal || !wadahRef.current) return;

        const wadah = wadahRef.current;
        wadah.innerHTML = '';
        const dpr = Math.min(window.devicePixelRatio || 1, 2);

        for (let i = 1; i <= doc.numPages; i++) {
          const hal = await doc.getPage(i);
          if (batal) return;
          const vpAwal = hal.getViewport({ scale: 1 });
          const lebarTarget = Math.min(820, wadah.clientWidth || 820);
          const skala = lebarTarget / vpAwal.width;
          const vp = hal.getViewport({ scale: skala * dpr });

          const kanvas = document.createElement('canvas');
          kanvas.width = vp.width;
          kanvas.height = vp.height;
          kanvas.style.width = `${Math.round(vpAwal.width * skala)}px`;
          kanvas.style.height = `${Math.round(vpAwal.height * skala)}px`;
          kanvas.style.display = 'block';
          kanvas.style.margin = '0 auto';
          kanvas.style.borderRadius = '6px';
          kanvas.style.boxShadow = '0 1px 4px rgba(15,23,41,.1)';

          await hal.render({ canvasContext: kanvas.getContext('2d'), viewport: vp }).promise;
          if (!batal && wadahRef.current) {
            wadah.appendChild(kanvas);
          }
        }
      } catch {
        if (!batal) setError('Gagal merender pratinjau PDF.');
      } finally {
        if (!batal) setMemuat(false);
      }
    }

    if (bytes) render();
    return () => {
      batal = true;
      doc?.destroy?.();
    };
  }, [bytes]);

  return (
    <div style={{ maxHeight: '68vh', overflowY: 'auto', background: '#f4f4f5', padding: 12, borderRadius: 8 }}>
      {memuat && <p className="redup kecil" style={{ textAlign: 'center', margin: '16px 0' }}>Memuat pratinjau sertifikat…</p>}
      {error && <p className="error" style={{ textAlign: 'center', margin: '16px 0' }}>{error}</p>}
      <div ref={wadahRef} style={{ display: 'flex', flexDirection: 'column', gap: 12 }} />
    </div>
  );
}
