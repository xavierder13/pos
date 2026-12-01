// src/components/inputs/TerminalSelect.jsx — pick a terminal (register) for a filter: "CODE · Name".
// `allowAll` adds "All terminals" → onChange(null). Loads up to 100 terminals once per mount.

import { useEffect, useState } from 'react';
import { Select } from 'antd';
import terminalApi from '../../services/terminals/terminalApi';

const ALL = 'all';

const TerminalSelect = ({ value, onChange, allowAll = false, ...rest }) => {
  const [terminals, setTerminals] = useState([]);

  useEffect(() => {
    let alive = true;
    terminalApi.getAll({ per_page: 100 }).then(({ data }) => alive && setTerminals(data.data)).catch(() => {});
    return () => { alive = false; };
  }, []);

  const options = terminals.map((t) => ({ value: t.id, label: `${t.code} · ${t.name}` }));
  return (
    <Select value={allowAll && (value === undefined || value === null) ? ALL : value} onChange={(v) => onChange?.(v === ALL ? null : v)}
      options={allowAll ? [{ value: ALL, label: 'All terminals' }, ...options] : options}
      placeholder="Terminal" showSearch={{ optionFilterProp: 'label' }} {...rest} />
  );
};

export default TerminalSelect;
