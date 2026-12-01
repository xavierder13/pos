// src/pages/register/CustomerModal.jsx — find the customer for this sale (name, phone or code), or add
// one (customer-create). Picking a senior / PWD customer offers their ID for the statutory discount.

import { useEffect, useRef, useState } from 'react';
import { App, Button, Empty, Input, List, Modal, Spin, Tag } from 'antd';
import { PlusOutlined, UserOutlined } from '@ant-design/icons';
import customerApi from '../../services/customers/customerApi';
import handleApiError from '../../utils/handleApiError';
import CustomerFormModal from '../customers/CustomerFormModal';

const CustomerModal = ({ current, canCreate, onPick, onClose }) => {
  const { message } = App.useApp();
  const [query, setQuery] = useState('');
  const [state, setState] = useState({ items: [], loading: true });
  const [adding, setAdding] = useState(null);
  const timer = useRef(null);

  useEffect(() => {
    clearTimeout(timer.current);
    timer.current = setTimeout(async () => {
      setState((s) => ({ ...s, loading: true }));
      try {
        const { data } = await customerApi.getAll({ search: query.trim() || undefined, active: 1, per_page: 12 });
        setState({ items: data.data, loading: false });
      } catch (error) {
        handleApiError(error, message);
        setState({ items: [], loading: false });
      }
    }, 250);
    return () => clearTimeout(timer.current);
  }, [query, message]);

  return (
    <Modal open centered width={560} keyboard={false} title="Customer" onCancel={onClose}
      footer={[
        current && <Button key="walkin" danger onClick={() => onPick(null)}>Walk-in (no customer)</Button>,
        canCreate && <Button key="add" icon={<PlusOutlined />} onClick={() => setAdding({ name: query.trim() })}>New customer</Button>,
        <Button key="close" onClick={onClose}>Close</Button>,
      ]}>
      <Input size="large" autoFocus allowClear prefix={<UserOutlined />} placeholder="Name, mobile number or code" value={query}
        onChange={(e) => setQuery(e.target.value)} onPressEnter={() => state.items.length === 1 && onPick(state.items[0])} />
      <div className="cust-results">
        {state.loading ? <Spin style={{ display: 'block', margin: '32px auto' }} />
          : state.items.length === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="No customer found" />
            : (
              <List dataSource={state.items} renderItem={(c) => (
                <List.Item className={`cust-row${current?.id === c.id ? ' is-current' : ''}`} onClick={() => onPick(c)}
                  actions={[<span key="p" className="money">{c.points} pts</span>]}>
                  <List.Item.Meta title={<>{c.name} {c.sc_pwd_type && <Tag color="purple">{c.sc_pwd_type === 'senior' ? 'Senior' : 'PWD'}</Tag>}</>}
                    description={[c.code, c.phone].filter(Boolean).join(' · ')} />
                </List.Item>
              )} />
            )}
      </div>
      {adding && <CustomerFormModal record={adding} onClose={() => setAdding(null)} onSaved={(c) => { setAdding(null); onPick(c); }} />}
    </Modal>
  );
};

export default CustomerModal;
