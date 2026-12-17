// src/components/inputs/UnitsEditor.jsx — a product's selling units besides its base one (Pack of 6, Box of 12): name, how
// many base units in one, its own barcode and price (empty = that many times the base price). Controlled: value = [unit],
// onChange(next). One controlled input (not a Form.List) so the dialog's preserve={false} can't drop rows.
import { Button, Input, InputNumber, Switch, Table, Tag, Tooltip } from 'antd';
import { BarcodeOutlined, DeleteOutlined, PlusOutlined } from '@ant-design/icons';
import MoneyInput from './MoneyInput';
import { formatMoney } from '../../utils/money';

const UnitsEditor = ({ value = [], onChange, basePrice = 0, baseUnit = 'pc', disabled }) => {
  const set = (i, patch) => onChange?.(value.map((u, j) => (j === i ? { ...u, ...patch } : u)));
  const add = () => onChange?.([...value, { name: '', factor: null, barcode: '', price: null, active: true }]);
  const remove = (i) => onChange?.(value.filter((_, j) => j !== i));

  return (
    <>
      {value.length > 0 && (
        <Table rowKey={(u, i) => u.id ?? `new-${i}`} size="small" pagination={false} dataSource={value} columns={[
          { title: 'Name', key: 'n', width: 150, render: (_, u, i) => (
            <Input value={u.name} maxLength={40} placeholder="e.g. Box" disabled={disabled} onChange={(e) => set(i, { name: e.target.value })}
              suffix={u.erp_uom ? <Tooltip title={`From the ERP (${u.erp_uom})`}><Tag style={{ marginInlineEnd: 0 }}>ERP</Tag></Tooltip> : null} />
          ) },
          { title: `${baseUnit} in one`, key: 'f', width: 110, render: (_, u, i) => (
            <InputNumber value={u.factor} min={0.001} max={99999} precision={3} placeholder="12" disabled={disabled || !!u.erp_uom}
              onChange={(v) => set(i, { factor: v })} style={{ width: '100%' }} />
          ) },
          { title: 'Barcode', key: 'b', render: (_, u, i) => (
            <Input value={u.barcode ?? ''} maxLength={64} prefix={<BarcodeOutlined />} disabled={disabled} onChange={(e) => set(i, { barcode: e.target.value })} />
          ) },
          { title: 'Price', key: 'p', width: 140, render: (_, u, i) => (
            <MoneyInput value={u.price} disabled={disabled} onChange={(v) => set(i, { price: v ?? null })}
              placeholder={u.factor ? formatMoney(Math.round(basePrice * u.factor)) : 'auto'} />
          ) },
          { title: 'On', key: 'a', width: 56, render: (_, u, i) => <Switch size="small" checked={u.active !== false} disabled={disabled} onChange={(v) => set(i, { active: v })} /> },
          { title: '', key: 'x', width: 40, render: (_, u, i) => (
            <Button type="text" danger icon={<DeleteOutlined />} disabled={disabled} onClick={() => remove(i)} aria-label={`Remove ${u.name || 'unit'}`} />
          ) },
        ]} />
      )}
      <Button icon={<PlusOutlined />} onClick={add} disabled={disabled || value.length >= 10} style={{ marginTop: 8 }}>Add a unit</Button>
    </>
  );
};

export default UnitsEditor;
