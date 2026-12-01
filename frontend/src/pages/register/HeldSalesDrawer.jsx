// src/pages/register/HeldSalesDrawer.jsx — tickets parked on the server by any till of this store:
// resume one (the sale on screen, if any, is parked in its place) or discard it.

import { Button, Drawer, Empty, Popconfirm, Spin } from 'antd';
import dayjs from 'dayjs';
import { formatMoney } from '../../utils/money';

const HeldSalesDrawer = ({ open, held, loading, onResume, onDrop, onClose }) => (
  <Drawer open={open} onClose={onClose} keyboard={false} title={`Held sales (${held.length})`} size={400}>
    {loading ? <Spin style={{ display: 'block', margin: '48px auto' }} /> : held.length === 0 ? (
      <Empty description="No held sales" />
    ) : (
      <ul className="held-list">
        {held.map((h) => {
          const lines = h.payload?.lines ?? [];
          return (
            <li key={h.id}>
              <div className="held-list__main">
                <strong>{h.label || h.payload?.customer?.name || `${lines.length} item${lines.length === 1 ? '' : 's'}`}</strong>
                <span>
                  {dayjs(h.created_at).format('h:mm A')} · {h.terminal?.code} · {h.user?.name}
                  <br />{lines.map((l) => l.name).slice(0, 2).join(', ')}{lines.length > 2 ? '…' : ''}
                </span>
              </div>
              <span className="money held-list__total">{formatMoney(h.total)}</span>
              <div className="held-list__actions">
                <Button type="primary" onClick={() => onResume(h)}>Resume</Button>
                <Popconfirm title="Discard this held sale?" okText="Discard" okButtonProps={{ danger: true }} onConfirm={() => onDrop(h)}>
                  <Button danger>Discard</Button>
                </Popconfirm>
              </div>
            </li>
          );
        })}
      </ul>
    )}
  </Drawer>
);

export default HeldSalesDrawer;
