/**
 * Every screen: layout (shop | staff | auto = by role), who may open it (any | client | staff | signed),
 * the permission module for staff screens, and either a render(view, params) function or a generic resource.
 */
import { renderHome, renderBrowse, renderProduct } from '../shop/catalog.js';
import { renderCart, renderCheckout } from '../shop/checkout.js';
import { renderMyOrders, renderOrder, renderWishlist, renderMyReturns, renderLoyalty, renderAddresses, renderPage } from '../shop/account.js';
import { renderNotifications, renderProfile, renderChat } from '../pages/common.js';
import { renderDoc } from '../pages/documents.js';
import { renderDashboard } from '../pages/dashboard.js';
import { renderProducts } from '../pages/products.js';
import { renderPos } from '../pages/pos.js';
import { renderOrders, renderDeliveries } from '../pages/orders.js';
import { renderInventory, renderStockCount, renderPurchaseOrders, renderCashClosing } from '../pages/stock.js';
import { renderReports, renderForecast, renderCommissions } from '../pages/insight.js';
import { renderRoles, renderSettings, renderSeason, renderSecurity, renderIntegrations, renderBackups, renderHealth } from '../pages/admin.js';
import { renderDesign } from '../pages/design.js';

const shop = (render, access = 'any', title = '') => ({ layout: 'shop', access, render, title });
const staff = (module, title, sub, render) => ({ layout: 'staff', access: 'staff', module, title, sub, render });
const res = (key, module) => ({ layout: 'staff', access: 'staff', module: module || key, resource: key });

export const ROUTES = {
  /* storefront */
  home: shop(renderHome),
  shop: shop((v, p) => renderBrowse(v, p, false), 'any', 'Shop'),
  specials: shop((v, p) => renderBrowse(v, p, true), 'any', 'Khmer New Year Specials'),
  product: shop(renderProduct),
  page: shop(renderPage),
  cart: shop(renderCart, 'any', 'Cart'),
  checkout: shop(renderCheckout, 'client', 'Checkout'),
  'my-orders': shop(renderMyOrders, 'client', 'My orders'),
  order: shop(renderOrder, 'client', 'Order'),
  wishlist: { ...shop(renderWishlist, 'client', 'Wishlist') },
  'my-returns': shop(renderMyReturns, 'client', 'My returns'),
  loyalty: shop(renderLoyalty, 'client', 'Loyalty points'),
  addresses: shop(renderAddresses, 'client', 'My addresses'),

  /* both: layout follows the role */
  notifications: { layout: 'auto', access: 'signed', title: 'Notifications', sub: 'Order updates, approvals, stock alerts and messages.', render: renderNotifications },
  profile: { layout: 'auto', access: 'signed', title: 'Profile', sub: 'Your details, language, notifications and password.', render: renderProfile },
  chat: { layout: 'auto', access: 'signed', title: 'Customer chat', sub: 'Answer customer questions; the history is kept.', render: renderChat, module: 'chat' },
  doc: { layout: 'auto', access: 'signed', title: 'Document', render: renderDoc },

  /* staff */
  dashboard: staff('dashboard', 'Dashboard', 'What is happening in the shop today.', renderDashboard),
  pos: staff('pos', 'POS — walk-in sales', 'Scan, take payment (cash, KHQR or both) and print the receipt.', renderPos),
  orders: staff('orders', 'Orders', 'Accept, pack, ship and deliver; payments and documents.', renderOrders),
  deliveries: staff('deliveries', 'Delivery board', 'Couriers, tracking numbers and delivery status.', renderDeliveries),
  returns: res('returns'),
  'cash-closing': staff('cash-closings', 'Daily cash closing', 'Compare the cash in the drawer with the cash sales recorded.', renderCashClosing),
  customers: res('customers'),
  reviews: res('reviews'),
  approvals: res('approvals'),
  promotions: res('promotions'),
  coupons: res('coupons'),
  products: staff('products', 'Products', 'Photos, variants, SKU / barcode, cost and price, Khmer New Year Special tag.', renderProducts),
  inventory: staff('inventory', 'Inventory control', 'Stock levels, reorder points, low-stock alerts and stock value.', renderInventory),
  'stock-movements': res('stock-movements', 'inventory'),
  'stock-adjustments': res('stock-adjustments'),
  'stock-count': staff('stock-adjustments', 'Stock count', 'Count the shelves; differences go for approval.', renderStockCount),
  'stock-requests': res('stock-requests'),
  'purchase-orders': staff('purchase-orders', 'Purchase orders', 'Order from suppliers, receive goods, record payments.', renderPurchaseOrders),
  suppliers: res('suppliers'),
  reports: staff('reports', 'Reports', 'Sales, profit and loss, stock value, tax, customers and sellers — print to PDF or export to Excel.', renderReports),
  forecast: staff('forecast', 'Sales forecast', 'Expected demand for the coming Khmer New Year, from past seasons.', renderForecast),
  commissions: staff('commissions', 'Commission & performance', 'Each seller’s sales and commission, with a monthly statement.', renderCommissions),
  users: res('users'),
  roles: staff('roles', 'Roles & permissions', 'What each role can view, add, edit, delete or export.', renderRoles),
  settings: staff('settings', 'System settings', 'Shop name, logo, exchange rate, tax, language, loyalty and commission.', renderSettings),
  design: staff('design', 'Design & theme', 'Choose the theme colours, the sign-in and banner pictures, and the decorations.', renderDesign),
  season: staff('season', 'Season mode', 'Switch the Khmer New Year look and banners (13–16 April).', renderSeason),
  security: staff('security', 'Security center', 'Password rules, sign-in limits, session timeout, two-step sign-in, sessions.', renderSecurity),
  integrations: staff('integrations', 'Integrations', 'KHQR, ABA PayWay, Wing, Telegram, SMS and email.', renderIntegrations),
  contents: res('contents'),
  'audit-logs': res('audit-logs'),
  backups: staff('backups', 'Backup & restore', 'Automatic daily backups and one-click restore.', renderBackups),
  health: staff('health', 'System health', 'Errors, storage use and failed tasks.', renderHealth),
  categories: res('categories'),
  brands: res('brands'),
  units: res('units'),
  provinces: res('provinces'),
  'delivery-zones': res('delivery-zones'),
  'payment-methods': res('payment-methods'),
  couriers: res('couriers'),
};
