// src/pages/register/OutboxDrawer.jsx — sales made while offline: waiting to be sent, or refused by the
// server (e.g. a price changed so the cash no longer covers it, or the shift was closed). A supervisor
// settles a refused one with the customer, then discards it here.

import { Alert, Button, Drawer, Empty, Popconfirm, Tag } from 'antd';
import { SyncOutlined } from '@ant-design/icons';
import dayjs from 'dayjs';
import { formatMoney } from '../../utils/money';

const OutboxDrawer = ({ open, outbox, canDiscard, onClose }) => (
  <Drawer open={open} onClose={onClose} keyboard={false} size={420} title={`Offline sales (${outbox.items.length})`}
    extra={<Button icon={<SyncOutlined spin={outbox.syncing} />} onClick={outbox.sync} disabled={outbox.syncing || !outbox.pending}>Send now</Button>}>
    <Alert type="info" showIcon style={{ marginBottom: 12 }}
      title="Sales made without a connection are sent automatically when it is back. Their invoice numbers are given then: reprint from the ⋮ menu." />
    {outbox.items.length === 0 ? <Empty description="Nothing waiting" /> : (
      <ul className="held-list">
        {outbox.items.map((i) => (
          <li key={i.id}>
            <div className="held-list__main">
              <strong>{dayjs(i.queuedAt).format('MMM D, h:mm A')} {i.status === 'failed' ? <Tag color="red">Refused</Tag> : <Tag color="blue">Waiting</Tag>}</strong>
              <span>{i.summary?.items} item(s){i.error ? <><br />{i.error}</> : null}</span>
            </div>
            <span className="money held-list__total">{formatMoney(i.summary?.total ?? 0)}</span>
            {i.status === 'failed' && canDiscard && (
              <div className="held-list__actions">
                <Popconfirm title="Discard this refused sale?" description="Settle it with the customer first." okText="Discard" okButtonProps={{ danger: true }}
                  onConfirm={() => outbox.discard(i.id)}>
                  <Button danger>Discard</Button>
                </Popconfirm>
              </div>
            )}
          </li>
        ))}
      </ul>
    )}
  </Drawer>
);

export default OutboxDrawer;
