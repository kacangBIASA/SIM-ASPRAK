import { useState } from 'react';
import { useSubJudul } from '../subjudul';
import Penandatangan from './Penandatangan';
import KanvasTemplate from './KanvasTemplate';
import Penerbitan from './Penerbitan';

/* Sertifikat (laboran): Penandatangan, Kanvas Desain Template, serta Penerbitan & Unduh Kosongan. */
const TAB = [
  ['penandatangan', 'Penandatangan'],
  ['kanvas', 'Desain template'],
  ['terbit', 'Penerbitan & Unduh'],
];

export default function Sertifikat() {
  const [tab, setTab] = useState('penandatangan');
  useSubJudul(tab === 'penandatangan' ? 'Penandatangan' : tab === 'kanvas' ? 'Desain Template' : 'Penerbitan & Unduh');

  return (
    <>
      <div className="tab-bar" role="tablist">
        {TAB.map(([k, label]) => (
          <button key={k} role="tab" aria-selected={tab === k} className={tab === k ? 'aktif' : ''} onClick={() => setTab(k)}>{label}</button>
        ))}
      </div>
      {tab === 'penandatangan' ? <Penandatangan /> : tab === 'kanvas' ? <KanvasTemplate /> : <Penerbitan />}
    </>
  );
}
