// src/pages/register/OpenShiftPanel.jsx — shown over the products while the terminal has no open shift:
// selling needs one. Count the opening float (the change in the drawer) and open it (shift-use).

import { useState } from 'react';
import { App, Button, Result } from 'antd';
import { LockOutlined } from '@ant-design/icons';
import MoneyInput from '../../components/inputs/MoneyInput';
import shiftApi from '../../services/shifts/shiftApi';
import handleApiError from '../../utils/handleApiError';

const OpenShiftPanel = ({ terminal, canOpen, onOpened }) => {
  const { message } = App.useApp();
  const [float, setFloat] = useState(null);
  const [saving, setSaving] = useState(false);

  const open = async () => {
    setSaving(true);
    try {
      const { data } = await shiftApi.open({ terminal_id: terminal.id, opening_float: float ?? 0 });
      message.success(data.message);
      onOpened(data.data);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Result className="reg-closed" icon={<LockOutlined />} title={`${terminal.name} is closed`}
      subTitle={canOpen ? 'Count the change in the drawer, then open the shift to start selling.' : 'Ask a supervisor to open a shift on this till.'}
      extra={canOpen && (
        <div className="reg-closed__form">
          <MoneyInput size="large" autoFocus value={float} onChange={setFloat} placeholder="Opening float" onPressEnter={open} aria-label="Opening float" />
          <Button type="primary" size="large" loading={saving} onClick={open}>Open shift</Button>
        </div>
      )} />
  );
};

export default OpenShiftPanel;
