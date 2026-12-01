// src/pages/register/SerialModal.jsx — a serial-numbered product: scan (or pick) the unit being sold. The
// units in stock at this store are listed as a help; the server checks the serial when the sale completes.

import { useEffect, useState } from 'react';
import { Button, Empty, Input, Modal, Spin, Tag } from 'antd';
import { BarcodeOutlined } from '@ant-design/icons';
import inventoryApi from '../../services/inventory/inventoryApi';

const SerialModal = ({ product, locationId, taken, onAdd, onClose }) => {
  const [serial, setSerial] = useState('');
  const [stock, setStock] = useState({ items: [], loading: true });

  useEffect(() => {
    let alive = true;
    inventoryApi.serials({ product_id: product.id, location_id: locationId, status: 'in_stock', per_page: 50 })
      .then(({ data }) => alive && setStock({ items: data.data, loading: false }))
      .catch(() => alive && setStock({ items: [], loading: false }));
    return () => { alive = false; };
  }, [product.id, locationId]);

  const add = (s) => { const v = s.trim(); if (v && !taken.includes(v)) onAdd(v); };
  const free = stock.items.filter((s) => !taken.includes(s.serial));

  return (
    <Modal open centered width={520} keyboard={false} title={`${product.name}: serial number`} onCancel={onClose}
      footer={<Button type="primary" disabled={!serial.trim() || taken.includes(serial.trim())} onClick={() => add(serial)}>Add</Button>}>
      <Input size="large" autoFocus prefix={<BarcodeOutlined />} placeholder="Scan or type the serial number" value={serial}
        onChange={(e) => setSerial(e.target.value)} onPressEnter={() => add(serial)} status={taken.includes(serial.trim()) ? 'error' : undefined} />
      <div style={{ marginTop: 12 }}>
        {stock.loading ? <Spin /> : free.length === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="No units listed in stock here" /> : (
          <>
            <div className="muted-sm" style={{ marginBottom: 6 }}>In stock at this store</div>
            {free.map((s) => <Tag key={s.id} className="serial-pick" onClick={() => add(s.serial)}>{s.serial}</Tag>)}
          </>
        )}
      </div>
    </Modal>
  );
};

export default SerialModal;
