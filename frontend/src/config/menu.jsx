// src/config/menu.jsx
//
// The sidebar menu and every page's title / breadcrumb, in one place.
// A page needs: its route in routes/permissionRoutes.jsx AND its entry here.
//
// Entry: { key, label, icon?, path?, permissions?, children? }
// - permissions: any one of them shows the entry ([] / absent = everyone;
//   the Administrator sees everything)
// - a group (children) shows when one of its children does
// - an entry with children is a collapsible module group (Sales, Inventory, …), as in the ERP:
//   only the group of the current page starts open, so the menu fits without scrolling

import {
  ApiOutlined, SyncOutlined,
  AuditOutlined, BarChartOutlined, CheckSquareOutlined, ClockCircleOutlined, DashboardOutlined, InboxOutlined, KeyOutlined, NodeIndexOutlined,
  QuestionCircleOutlined, SafetyOutlined, SettingOutlined, ShopOutlined, ShoppingCartOutlined, TagsOutlined, TeamOutlined, ToolOutlined,
} from '@ant-design/icons';

// the cashier's sell screen: full screen, outside the back-office shell
export const REGISTER_PATH = '/register';
export const REGISTER_PERMISSION = 'register-use';

const menu = [
  { key: 'dashboard', label: 'Dashboard', icon: <DashboardOutlined />, path: '/' },
  { key: 'approvals', label: 'Approvals', icon: <CheckSquareOutlined />, path: '/approvals' },
  {
    key: 'sell', label: 'Sales', icon: <ShopOutlined />,
    children: [
      { key: 'register', label: 'Register', path: REGISTER_PATH, permissions: [REGISTER_PERMISSION] },
      { key: 'sales', label: 'Sales', path: '/sales', permissions: ['sale-list', 'sale-return'] },
      { key: 'shifts', label: 'Shifts', path: '/shifts', permissions: ['shift-list'] },
      { key: 'customers', label: 'Customers', path: '/customers', permissions: ['customer-list'] },
    ],
  },
  {
    key: 'inventory', label: 'Inventory', icon: <InboxOutlined />,
    children: [
      { key: 'stock', label: 'Stock', path: '/inventory/stock', permissions: ['inventory-list'] },
      { key: 'stock-documents', label: 'Stock documents', path: '/inventory/documents', permissions: ['inventory-list'] },
      { key: 'stock-movements', label: 'Movements', path: '/inventory/movements', permissions: ['inventory-list'] },
      { key: 'lots-serials', label: 'Lots & serials', path: '/inventory/lots', permissions: ['inventory-list'] },
      { key: 'stock-counts', label: 'Stock counts', path: '/inventory/counts', permissions: ['inventory-list'] },
    ],
  },
  {
    key: 'purchasing', label: 'Purchasing', icon: <ShoppingCartOutlined />,
    children: [
      { key: 'purchase-orders', label: 'Purchase orders', path: '/purchasing/orders', permissions: ['purchase-order-list'] },
      { key: 'suppliers', label: 'Suppliers', path: '/suppliers', permissions: ['supplier-list'] },
    ],
  },
  {
    key: 'catalog', label: 'Catalog', icon: <TagsOutlined />,
    children: [
      { key: 'products', label: 'Products', path: '/products', permissions: ['product-list'] },
      { key: 'categories', label: 'Categories', path: '/categories', permissions: ['category-list'] },
      { key: 'modifier-groups', label: 'Modifiers', path: '/modifier-groups', permissions: ['modifier-group-list'] },
    ],
  },
  {
    key: 'reports', label: 'Reports', icon: <BarChartOutlined />,
    children: [
      { key: 'sales-report', label: 'Sales report', path: '/reports/sales', permissions: ['report-view'] },
    ],
  },
  {
    key: 'setup', label: 'Setup', icon: <ToolOutlined />,
    children: [
      { key: 'store-settings', label: 'Store', path: '/settings/store', permissions: ['store-setting-edit'] },
      { key: 'terminals', label: 'Terminals', path: '/terminals', permissions: ['terminal-list'] },
      { key: 'locations', label: 'Locations', path: '/locations', permissions: ['location-list'] },
    ],
  },
  {
    key: 'administration',
    label: 'Administration',
    icon: <SettingOutlined />,
    children: [
      { key: 'users', label: 'Users', icon: <TeamOutlined />, path: '/administration/users', permissions: ['user-list'] },
      { key: 'roles', label: 'Roles', icon: <SafetyOutlined />, path: '/administration/roles', permissions: ['role-list'] },
      { key: 'permissions', label: 'Permissions', icon: <KeyOutlined />, path: '/administration/permissions', permissions: ['permission-list'] },
      { key: 'audit-trail', label: 'Audit Trail', icon: <AuditOutlined />, path: '/administration/audit-trail', permissions: ['audit-trail-list'] },
      { key: 'approval-flows', label: 'Approval Flows', icon: <NodeIndexOutlined />, path: '/administration/approval-flows', permissions: ['approval-flow-edit'] },
      { key: 'session-settings', label: 'Session Settings', icon: <ClockCircleOutlined />, path: '/administration/session-settings', permissions: ['session-setting-edit'] },
      { key: 'erp-connection', label: 'ERP Connection', icon: <ApiOutlined />, path: '/administration/erp-connection', permissions: ['erp-connection-edit', 'erp-sync-list'] },
      { key: 'erp-sync', label: 'ERP Sync', icon: <SyncOutlined />, path: '/administration/erp-sync', permissions: ['erp-sync-list'] },
    ],
  },
  // [make:module menu] — generated modules' entries go above this line (move them into their module's group)
  // the user guide: every signed-in user (each article is filtered by the permissions of its feature)
  { key: 'help', label: 'Help Center', icon: <QuestionCircleOutlined />, path: '/help' },
];

// pages not in the menu: path → title
export const extraTitles = {
  '/profile': 'My Profile',
  '/notifications': 'Notifications',
  '/unauthorize': 'Unauthorized',
};

// a record's pages under a menu entry (view / edit …): the entry stays
// selected and the breadcrumb ends in `label`. Add one per detail route.
export const detailRoutes = [
  { pattern: /^\/administration\/users\/\d+$/, parent: '/administration/users', label: 'View User' },
  { pattern: /^\/administration\/roles\/\d+$/, parent: '/administration/roles', label: 'View Role' },
  { pattern: /^\/approvals\/\d+$/, parent: '/approvals', label: 'Request' },
  { pattern: /^\/locations\/\d+$/, parent: '/locations', label: 'View Location' },
  { pattern: /^\/categories\/\d+$/, parent: '/categories', label: 'View Category' },
  { pattern: /^\/products\/\d+$/, parent: '/products', label: 'View Product' },
  { pattern: /^\/inventory\/documents\/\d+$/, parent: '/inventory/documents', label: 'Document' },
  { pattern: /^\/terminals\/\d+$/, parent: '/terminals', label: 'View Terminal' },
  { pattern: /^\/customers\/\d+$/, parent: '/customers', label: 'View Customer' },
  { pattern: /^\/suppliers\/\d+$/, parent: '/suppliers', label: 'View Supplier' },
  { pattern: /^\/sales\/[0-9A-Z]{26}$/, parent: '/sales', label: 'Sale' },
  { pattern: /^\/shifts\/\d+$/, parent: '/shifts', label: 'Shift' },
  { pattern: /^\/purchasing\/orders\/\d+$/, parent: '/purchasing/orders', label: 'Purchase order' },
  { pattern: /^\/inventory\/counts\/\d+$/, parent: '/inventory/counts', label: 'Count sheet' },
  { pattern: /^\/modifier-groups\/\d+$/, parent: '/modifier-groups', label: 'View Modifier Group' },
  { pattern: /^\/help\/[a-z0-9-]+$/, parent: '/help', label: 'Article' },
  // [make:module detail]
];

const findEntry = (path, entries, trail) => {
  for (const entry of entries) {
    if (entry.path === path) return [...trail, entry];
    if (entry.children) {
      const found = findEntry(path, entry.children, [...trail, entry]);
      if (found) return found;
    }
  }
  return null;
};

// [ancestors…, entry] for a path, from the menu tree; a detail route adds a
// last { key: <parent's key>, label, detail: true } after its parent entry
export const findTrail = (path) => {
  const exact = findEntry(path, menu, []);
  if (exact) return exact;
  const detail = detailRoutes.find((d) => d.pattern.test(path));
  if (!detail) return null;
  const parent = findEntry(detail.parent, menu, []);
  return parent ? [...parent, { key: parent.at(-1).key, label: detail.label, detail: true }] : null;
};

// every page entry (with path) and its section labels — for the menu search
export const flattenMenu = (entries = menu, sections = []) => entries.flatMap((entry) => (entry.children
  ? flattenMenu(entry.children, [...sections, entry.label])
  : [{ ...entry, sections }]));

export default menu;
