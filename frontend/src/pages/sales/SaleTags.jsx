// src/pages/sales/SaleTags.jsx — a sale's type / status / senior-PWD tags, shared by the sales pages.

import { Tag } from 'antd';
import { STATUTORY_LABELS } from '../../services/sales/saleApi';

const SaleTags = ({ sale }) => (
  <>
    {sale.type === 'return' ? <Tag color="cyan">Return</Tag> : <Tag color="volcano">Sale</Tag>}
    {sale.status === 'voided' && <Tag color="red">Voided</Tag>}
    {sale.statutory_type && <Tag color="purple">{STATUTORY_LABELS[sale.statutory_type]}</Tag>}
  </>
);

export default SaleTags;
