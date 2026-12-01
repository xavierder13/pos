// src/components/inputs/SupplierSelect.jsx — pick an active supplier ("CODE · Name"), searched on the server.

import { useEffect, useRef, useState } from 'react';
import { Select, Spin } from 'antd';
import supplierApi from '../../services/suppliers/supplierApi';

const SupplierSelect = ({ value, onChange, initial, ...rest }) => {
  const [options, setOptions] = useState(initial ? [{ value: initial.id, label: `${initial.code} · ${initial.name}` }] : []);
  const [loading, setLoading] = useState(false);
  const timer = useRef(null);

  const search = (text) => {
    clearTimeout(timer.current);
    timer.current = setTimeout(async () => {
      setLoading(true);
      try {
        const { data } = await supplierApi.getAll({ search: text || undefined, active: 1, per_page: 30 });
        setOptions(data.data.map((s) => ({ value: s.id, label: `${s.code} · ${s.name}` })));
      } catch {
        setOptions([]);
      } finally {
        setLoading(false);
      }
    }, 250);
  };

  useEffect(() => () => clearTimeout(timer.current), []);

  return (
    <Select showSearch={{ filterOption: false, onSearch: search }} value={value} onChange={onChange} options={options}
      placeholder="Supplier" notFoundContent={loading ? <Spin size="small" /> : 'No match'}
      onFocus={() => options.length <= 1 && search('')} {...rest} />
  );
};

export default SupplierSelect;
