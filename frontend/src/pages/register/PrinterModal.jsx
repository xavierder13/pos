// src/pages/register/PrinterModal.jsx — this till's printer: the browser's print dialog, or the local print
// agent (ESC/POS receipt printer + cash drawer; see agent/README.md). Test print, and "Open drawer" without a
// sale, which needs a reason and is recorded on the shift (pos-domain invariant 5).

import { useState } from 'react';
import { Alert, App, Button, Divider, Input, Modal, Radio, Segmented, Space, Switch } from 'antd';
import { InboxOutlined, PrinterOutlined } from '@ant-design/icons';
import shiftApi from '../../services/shifts/shiftApi';
import handleApiError from '../../utils/handleApiError';
import { agentDrawer, agentPrint, agentStatus, savePrinter } from '../../utils/printer';

const PrinterModal = ({ printer, shift, canOpenDrawer, onChange, onShift, onClose }) => {
  const { message } = App.useApp();
  const [p, setP] = useState(printer);
  const [status, setStatus] = useState(null);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (patch) => setP((cur) => ({ ...cur, ...patch }));

  const check = async () => {
    try { const s = await agentStatus(p); setStatus({ ok: true, text: `Connected: ${s.printer} (agent ${s.version})` }); } catch (e) { setStatus({ ok: false, text: `Not reachable: ${e.message}` }); }
  };
  const test = async () => {
    try { await agentPrint(p, `**TEST PRINT\n${'-'.repeat(p.cols)}\n${'1234567890'.repeat(Math.ceil(p.cols / 10)).slice(0, p.cols)}\n${new Date().toLocaleString()}`); message.success('Sent to the printer.'); } catch (e) { message.error(e.message); }
  };
  const noSale = async () => {
    setBusy(true);
    try {
      const { data } = await shiftApi.cash(shift.id, { type: 'no_sale', reason: reason.trim() });
      onShift(data.data);
      if (p.mode === 'agent') await agentDrawer(p).catch((e) => message.error(`Recorded, but the drawer didn't open: ${e.message}`));
      message.success(data.message);
      setReason('');
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal open centered width={520} keyboard={false} title="Printer & cash drawer" onCancel={onClose}
      footer={[<Button key="c" onClick={onClose}>Cancel</Button>, <Button key="s" type="primary" onClick={() => { savePrinter(p); onChange(p); onClose(); }}>Save</Button>]}>
      <Radio.Group value={p.mode} onChange={(e) => set({ mode: e.target.value })} style={{ display: 'grid', gap: 8 }}>
        <Radio value="browser">Browser print dialog (any printer)</Radio>
        <Radio value="agent">Print agent on this computer (receipt printer + cash drawer)</Radio>
      </Radio.Group>
      {p.mode === 'agent' && (
        <Space orientation="vertical" size={10} style={{ width: '100%', marginTop: 14 }}>
          <Space.Compact block>
            <Input value={p.url} onChange={(e) => set({ url: e.target.value })} placeholder="http://127.0.0.1:9120" />
            <Button onClick={check}>Check</Button>
            <Button icon={<PrinterOutlined />} onClick={test}>Test</Button>
          </Space.Compact>
          {status && <Alert type={status.ok ? 'success' : 'error'} showIcon title={status.text} />}
          <Segmented block value={p.cols} onChange={(cols) => set({ cols })} options={[{ value: 32, label: '58 mm paper (32 chars)' }, { value: 48, label: '80 mm paper (48 chars)' }]} />
          <span><Switch size="small" checked={p.drawerOnCash} onChange={(drawerOnCash) => set({ drawerOnCash })} /> Open the drawer after a cash sale</span>
        </Space>
      )}
      {canOpenDrawer && shift && (
        <>
          <Divider titlePlacement="start" plain>Open drawer without a sale</Divider>
          <Space.Compact block>
            <Input placeholder="Reason (required), e.g. change for a customer" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} />
            <Button icon={<InboxOutlined />} loading={busy} disabled={!reason.trim()} onClick={noSale}>Open drawer</Button>
          </Space.Compact>
        </>
      )}
    </Modal>
  );
};

export default PrinterModal;
