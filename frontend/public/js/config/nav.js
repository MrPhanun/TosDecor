/**
 * Staff sidebar. Every link names the permission module it needs; the sidebar shows only what the
 * signed-in role may view (the Administrator edits this in Roles & permissions).
 *   ['group', label]   |   [route, label, icon, module]
 */
const g = (label) => ['group', label];

export const STAFF_NAV = [
  ['dashboard', 'Dashboard', 'home', 'dashboard'],
  g('Sales'),
  ['pos', 'POS (walk-in sales)', 'scan', 'pos'],
  ['orders', 'Orders', 'cart', 'orders'],
  ['deliveries', 'Deliveries', 'truck', 'deliveries'],
  ['returns', 'Returns & refunds', 'undo', 'returns'],
  ['chat', 'Customer chat', 'chat', 'chat'],
  ['cash-closing', 'Daily cash closing', 'receipt', 'cash-closings'],
  ['customers', 'Customers', 'heart', 'customers'],
  ['reviews', 'Reviews', 'star', 'reviews'],
  g('Pricing'),
  ['approvals', 'Approval center', 'check', 'approvals'],
  ['promotions', 'Promotions', 'sparkle', 'promotions'],
  ['coupons', 'Coupons', 'tag', 'coupons'],
  g('Catalogue & stock'),
  ['products', 'Products', 'gift', 'products'],
  ['inventory', 'Inventory', 'box', 'inventory'],
  ['stock-movements', 'Stock movements', 'layers', 'inventory'],
  ['stock-adjustments', 'Adjustments & counts', 'clipboard', 'stock-adjustments'],
  ['stock-requests', 'Stock requests', 'refresh', 'stock-requests'],
  ['purchase-orders', 'Purchase orders', 'file', 'purchase-orders'],
  ['suppliers', 'Suppliers', 'store', 'suppliers'],
  g('Insight'),
  ['reports', 'Reports', 'chart', 'reports'],
  ['forecast', 'Sales forecast', 'trend', 'forecast'],
  ['commissions', 'Commission & performance', 'award', 'commissions'],
  g('Administration'),
  ['users', 'Users & accounts', 'users', 'users'],
  ['roles', 'Roles & permissions', 'shield', 'roles'],
  ['settings', 'System settings', 'settings', 'settings'],
  ['design', 'Design & theme', 'layers', 'design'],
  ['season', 'Season mode', 'sparkle', 'season'],
  ['security', 'Security center', 'lock', 'security'],
  ['integrations', 'Integrations', 'link', 'integrations'],
  ['contents', 'Content (banners, FAQ…)', 'file', 'contents'],
  ['audit-logs', 'Audit trail', 'list', 'audit-logs'],
  ['backups', 'Backup & restore', 'database', 'backups'],
  ['health', 'System health', 'alert', 'health'],
  g('Master data'),
  ['categories', 'Categories', 'layers', 'categories'],
  ['brands', 'Brands', 'tag', 'brands'],
  ['units', 'Units', 'list', 'units'],
  ['provinces', 'Provinces & delivery fees', 'pin', 'provinces'],
  ['delivery-zones', 'Delivery zones', 'truck', 'delivery-zones'],
  ['payment-methods', 'Payment methods', 'card', 'payment-methods'],
  ['couriers', 'Couriers', 'truck', 'couriers'],
];

/** client account menu (storefront) */
export const CLIENT_MENU = [
  ['my-orders', 'My orders', 'cart'], ['wishlist', 'Wishlist', 'heart'], ['my-returns', 'My returns', 'undo'], ['loyalty', 'Loyalty points', 'award'],
  ['addresses', 'My addresses', 'pin'], ['chat', 'Chat with us', 'chat'], ['notifications', 'Notifications', 'bell'], ['profile', 'Profile', 'user'],
];
