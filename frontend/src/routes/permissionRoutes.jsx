// src/routes/permissionRoutes.jsx
//
// The signed-in pages: { permissions, path, element }. `permissions`: any
// one of them opens the page ([] = every signed-in user; the Administrator
// opens every page). Each page also needs its entry in config/menu.jsx.
// `layout: 'register'` renders the page full screen in RegisterLayout instead of
// the back-office shell (MainLayout).
// Pages load lazily (one chunk each); MainLayout shows a spinner meanwhile.

import { lazy } from 'react';
import { REGISTER_PATH, REGISTER_PERMISSION } from '../config/menu';

const DashboardPage   = lazy(() => import('../pages/dashboard/DashboardPage'));
const ProfilePage     = lazy(() => import('../pages/profile/ProfilePage'));
const UserIndex       = lazy(() => import('../pages/administration/users/UserIndex'));
const UserView        = lazy(() => import('../pages/administration/users/UserView'));
const RoleIndex       = lazy(() => import('../pages/administration/roles/RoleIndex'));
const RoleView        = lazy(() => import('../pages/administration/roles/RoleView'));
const PermissionIndex = lazy(() => import('../pages/administration/permissions/PermissionIndex'));
const AuditTrailIndex = lazy(() => import('../pages/administration/audit_trail/AuditTrailIndex'));
const SessionSettingsPage = lazy(() => import('../pages/administration/session_settings/SessionSettingsPage'));
const NotificationsPage = lazy(() => import('../pages/notifications/NotificationsPage'));
const ApprovalIndex = lazy(() => import('../pages/approvals/ApprovalIndex'));
const ApprovalView = lazy(() => import('../pages/approvals/ApprovalView'));
const ApprovalFlowIndex = lazy(() => import('../pages/administration/approval_flows/ApprovalFlowIndex'));
const RegisterPage = lazy(() => import('../pages/register/RegisterPage'));
const LocationIndex = lazy(() => import('../pages/locations/LocationIndex'));
const LocationView = lazy(() => import('../pages/locations/LocationView'));
const CategoryIndex = lazy(() => import('../pages/categories/CategoryIndex'));
const CategoryView = lazy(() => import('../pages/categories/CategoryView'));
const ProductIndex = lazy(() => import('../pages/products/ProductIndex'));
const ProductView = lazy(() => import('../pages/products/ProductView'));
const StockIndex = lazy(() => import('../pages/inventory/StockIndex'));
const StockDocumentIndex = lazy(() => import('../pages/inventory/DocumentIndex'));
const StockDocumentView = lazy(() => import('../pages/inventory/DocumentView'));
const StockMovementIndex = lazy(() => import('../pages/inventory/MovementIndex'));
const TerminalIndex = lazy(() => import('../pages/terminals/TerminalIndex'));
const TerminalView = lazy(() => import('../pages/terminals/TerminalView'));
const CustomerIndex = lazy(() => import('../pages/customers/CustomerIndex'));
const CustomerView = lazy(() => import('../pages/customers/CustomerView'));
const SupplierIndex = lazy(() => import('../pages/suppliers/SupplierIndex'));
const SupplierView = lazy(() => import('../pages/suppliers/SupplierView'));
const SaleIndex = lazy(() => import('../pages/sales/SaleIndex'));
const SaleView = lazy(() => import('../pages/sales/SaleView'));
const ShiftIndex = lazy(() => import('../pages/shifts/ShiftIndex'));
const ShiftView = lazy(() => import('../pages/shifts/ShiftView'));
const SalesReportPage = lazy(() => import('../pages/reports/SalesReportPage'));
const StoreSettingsPage = lazy(() => import('../pages/settings/StoreSettingsPage'));
const ErpConnectionPage = lazy(() => import('../pages/erp/ErpConnectionPage'));
const ErpSyncPage = lazy(() => import('../pages/erp/ErpSyncPage'));
const PurchaseOrderIndex = lazy(() => import('../pages/purchasing/PurchaseOrderIndex'));
const PurchaseOrderView = lazy(() => import('../pages/purchasing/PurchaseOrderView'));
const CountIndex = lazy(() => import('../pages/inventory/CountIndex'));
const LotSerialPage = lazy(() => import('../pages/inventory/LotSerialPage'));
const CountView = lazy(() => import('../pages/inventory/CountView'));
const ModifierGroupIndex = lazy(() => import('../pages/modifier_groups/ModifierGroupIndex'));
const ModifierGroupView = lazy(() => import('../pages/modifier_groups/ModifierGroupView'));
const HelpCenterPage = lazy(() => import('../pages/help/HelpCenterPage'));
const HelpArticlePage = lazy(() => import('../pages/help/HelpArticlePage'));
// [make:module imports]

const permissionRoutes = [
  { permissions: [], path: '/', element: <DashboardPage /> },
  { permissions: [], path: '/profile', element: <ProfilePage /> },
  { permissions: [], path: '/notifications', element: <NotificationsPage /> },
  { permissions: [], path: '/approvals', element: <ApprovalIndex /> },
  { permissions: [], path: '/approvals/:id', element: <ApprovalView /> },
  { permissions: [], path: '/help', element: <HelpCenterPage /> },
  { permissions: [], path: '/help/:articleId', element: <HelpArticlePage /> },

  // ── Sell ──
  { permissions: [REGISTER_PERMISSION], path: REGISTER_PATH, element: <RegisterPage />, layout: 'register' },

  // ── Administration ──
  { permissions: ['user-list'], path: '/administration/users', element: <UserIndex /> },
  { permissions: ['user-list', 'user-edit'], path: '/administration/users/:id', element: <UserView /> },
  { permissions: ['role-list'], path: '/administration/roles', element: <RoleIndex /> },
  { permissions: ['role-list', 'role-edit'], path: '/administration/roles/:id', element: <RoleView /> },
  { permissions: ['permission-list'], path: '/administration/permissions', element: <PermissionIndex /> },
  { permissions: ['audit-trail-list'], path: '/administration/audit-trail', element: <AuditTrailIndex /> },
  { permissions: ['session-setting-edit'], path: '/administration/session-settings', element: <SessionSettingsPage /> },
  { permissions: ['erp-connection-edit', 'erp-sync-list'], path: '/administration/erp-connection', element: <ErpConnectionPage /> },
  { permissions: ['erp-sync-list'], path: '/administration/erp-sync', element: <ErpSyncPage /> },
  { permissions: ['approval-flow-edit'], path: '/administration/approval-flows', element: <ApprovalFlowIndex /> },

  { permissions: ['location-list'], path: '/locations', element: <LocationIndex /> },
  { permissions: ['location-list', 'location-edit'], path: '/locations/:id', element: <LocationView /> },
  { permissions: ['category-list'], path: '/categories', element: <CategoryIndex /> },
  { permissions: ['category-list', 'category-edit'], path: '/categories/:id', element: <CategoryView /> },
  { permissions: ['product-list'], path: '/products', element: <ProductIndex /> },
  { permissions: ['product-list', 'product-edit'], path: '/products/:id', element: <ProductView /> },
  // ── Inventory ──
  { permissions: ['inventory-list'], path: '/inventory/stock', element: <StockIndex /> },
  { permissions: ['inventory-list'], path: '/inventory/documents', element: <StockDocumentIndex /> },
  { permissions: ['inventory-list'], path: '/inventory/documents/:id', element: <StockDocumentView /> },
  { permissions: ['inventory-list'], path: '/inventory/movements', element: <StockMovementIndex /> },

  { permissions: ['terminal-list'], path: '/terminals', element: <TerminalIndex /> },
  { permissions: ['terminal-list', 'terminal-edit'], path: '/terminals/:id', element: <TerminalView /> },
  { permissions: ['customer-list'], path: '/customers', element: <CustomerIndex /> },
  { permissions: ['customer-list', 'customer-edit'], path: '/customers/:id', element: <CustomerView /> },
  { permissions: ['supplier-list'], path: '/suppliers', element: <SupplierIndex /> },
  { permissions: ['supplier-list', 'supplier-edit'], path: '/suppliers/:id', element: <SupplierView /> },
  // ── Sales, shifts, reports, settings ──
  { permissions: ['sale-list', 'sale-return'], path: '/sales', element: <SaleIndex /> },
  { permissions: ['sale-list', 'sale-return', 'register-use'], path: '/sales/:id', element: <SaleView /> },
  { permissions: ['shift-list'], path: '/shifts', element: <ShiftIndex /> },
  { permissions: ['shift-list', 'shift-use'], path: '/shifts/:id', element: <ShiftView /> },
  { permissions: ['report-view'], path: '/reports/sales', element: <SalesReportPage /> },
  { permissions: ['store-setting-edit'], path: '/settings/store', element: <StoreSettingsPage /> },
  // ── Purchasing & counts ──
  { permissions: ['purchase-order-list'], path: '/purchasing/orders', element: <PurchaseOrderIndex /> },
  { permissions: ['purchase-order-list'], path: '/purchasing/orders/:id', element: <PurchaseOrderView /> },
  { permissions: ['inventory-list'], path: '/inventory/lots', element: <LotSerialPage /> },
  { permissions: ['inventory-list'], path: '/inventory/counts', element: <CountIndex /> },
  { permissions: ['inventory-list'], path: '/inventory/counts/:id', element: <CountView /> },

  { permissions: ['modifier-group-list'], path: '/modifier-groups', element: <ModifierGroupIndex /> },
  { permissions: ['modifier-group-list', 'modifier-group-edit'], path: '/modifier-groups/:id', element: <ModifierGroupView /> },
  // [make:module routes] — `make module name=X` adds new modules above this line
];

export default permissionRoutes;
