/**
 * Khmer / English. Strings are written in English in the code and looked up here; anything not in the
 * dictionary shows in English. The choice is stored in the browser and in the signed-in user's profile.
 */
const KEY = 'tos_lang';

const KM = {
  /* common */
  'Home': 'ទំព័រដើម', 'Shop': 'ហាង', 'Search': 'ស្វែងរក', 'Search decorations…': 'ស្វែងរកគ្រឿងតុបតែង…', 'Sign in': 'ចូល', 'Sign out': 'ចាកចេញ', 'Register': 'ចុះឈ្មោះ', 'Create account': 'បង្កើតគណនី',
  'Save': 'រក្សាទុក', 'Save changes': 'រក្សាទុកការកែប្រែ', 'Cancel': 'បោះបង់', 'Close': 'បិទ', 'Edit': 'កែប្រែ', 'Delete': 'លុប', 'Add': 'បន្ថែម', 'Restore': 'ស្ដារ', 'Back': 'ត្រឡប់',
  'Yes': 'បាទ/ចាស', 'No': 'ទេ', 'All': 'ទាំងអស់', 'Previous': 'មុន', 'Next': 'បន្ទាប់', 'Loading…': 'កំពុងផ្ទុក…', 'Print': 'បោះពុម្ព', 'Download PDF': 'ទាញយក PDF', 'Export Excel': 'នាំចេញ Excel',
  'Showing': 'បង្ហាញ', 'of': 'នៃ', 'Status': 'ស្ថានភាព', 'Date': 'កាលបរិច្ឆេទ', 'Total': 'សរុប', 'Name': 'ឈ្មោះ', 'Phone': 'ទូរស័ព្ទ', 'Email': 'អ៊ីមែល', 'Password': 'ពាក្យសម្ងាត់',
  'Confirm password': 'បញ្ជាក់ពាក្យសម្ងាត់', 'Note': 'កំណត់ចំណាំ', 'Reason': 'មូលហេតុ', 'Quantity': 'ចំនួន', 'Price': 'តម្លៃ', 'Notifications': 'ការជូនដំណឹង', 'Mark all as read': 'សម្គាល់ថាបានអានទាំងអស់',
  'Dark mode': 'ពណ៌ងងឹត', 'Light mode': 'ពណ៌ភ្លឺ', 'Language': 'ភាសា', 'Deleted': 'បានលុប', 'Saved': 'បានរក្សាទុក', 'Trash': 'ធុងសំរាម', 'Something went wrong.': 'មានបញ្ហាកើតឡើង។',
  'No results.': 'គ្មានលទ្ធផល។', 'Nothing here yet.': 'មិនទាន់មានអ្វីនៅទីនេះ។', 'Required': 'ចាំបាច់', 'Optional': 'មិនចាំបាច់', 'Details': 'ព័ត៌មានលម្អិត', 'Actions': 'សកម្មភាព', 'View': 'មើល',
  /* storefront */
  'Khmer New Year Specials': 'ពិសេសចូលឆ្នាំខ្មែរ', 'New Year Specials': 'ពិសេសឆ្នាំថ្មី', 'Specials': 'ពិសេស', 'Categories': 'ប្រភេទ', 'All products': 'ផលិតផលទាំងអស់', 'Best sellers': 'លក់ដាច់បំផុត',
  'New arrivals': 'ទំនិញមកដល់ថ្មី', 'Shop by category': 'ទិញតាមប្រភេទ', 'See all': 'មើលទាំងអស់', 'Add to cart': 'ដាក់ក្នុងកន្ត្រក', 'Added to cart': 'បានដាក់ក្នុងកន្ត្រក', 'Buy now': 'ទិញឥឡូវ',
  'In stock': 'មានក្នុងស្តុក', 'Low stock': 'ស្តុកជិតអស់', 'Out of stock': 'អស់ស្តុក', 'Only': 'នៅសល់តែ', 'left': 'ទៀត', 'Reviews': 'ការវាយតម្លៃ', 'No reviews yet.': 'មិនទាន់មានការវាយតម្លៃ។',
  'Size': 'ទំហំ', 'Color': 'ពណ៌', 'Option': 'ជម្រើស', 'You may also like': 'អ្នកប្រហែលជាចូលចិត្ត', 'Sort': 'តម្រៀប', 'Newest': 'ថ្មីបំផុត', 'Price: low to high': 'តម្លៃ៖ ទាបទៅខ្ពស់',
  'Price: high to low': 'តម្លៃ៖ ខ្ពស់ទៅទាប', 'Most popular': 'ពេញនិយមបំផុត', 'Top rated': 'ពិន្ទុខ្ពស់បំផុត', 'Min $': 'អប្បបរមា $', 'Max $': 'អតិបរមា $', 'Apply': 'អនុវត្ត', 'Clear': 'សម្អាត',
  'products': 'ផលិតផល', 'Flash sale': 'លក់បញ្ចុះតម្លៃភ្លាមៗ', 'Ends in': 'បញ្ចប់ក្នុង', 'Sale': 'បញ្ចុះតម្លៃ', 'Wishlist': 'បញ្ជីប្រាថ្នា', 'Saved for later': 'រក្សាទុកសម្រាប់ពេលក្រោយ',
  'Your wishlist is empty.': 'បញ្ជីប្រាថ្នារបស់អ្នកទទេ។', 'Cart': 'កន្ត្រក', 'Your cart': 'កន្ត្រករបស់អ្នក', 'Your cart is empty.': 'កន្ត្រករបស់អ្នកទទេ។', 'Continue shopping': 'បន្តការទិញ',
  'Checkout': 'ទូទាត់ប្រាក់', 'Subtotal': 'សរុបរង', 'Discounts': 'ការបញ្ចុះតម្លៃ', 'Promotions': 'ប្រូម៉ូសិន', 'Coupon': 'គូប៉ុង', 'Coupon code': 'លេខកូដគូប៉ុង', 'Delivery': 'ការដឹកជញ្ជូន',
  'Delivery fee': 'ថ្លៃដឹកជញ្ជូន', 'Gift wrap': 'វេចខ្ចប់កាដូ', 'Tax': 'ពន្ធ', 'incl.': 'រួមបញ្ចូល', 'Grand total': 'សរុបរួម', 'Loyalty points': 'ពិន្ទុសមាជិក', 'Use points': 'ប្រើពិន្ទុ',
  'points': 'ពិន្ទុ', 'You will earn': 'អ្នកនឹងទទួលបាន', 'Delivery address': 'អាសយដ្ឋានដឹកជញ្ជូន', 'Add address': 'បន្ថែមអាសយដ្ឋាន', 'Payment method': 'វិធីបង់ប្រាក់', 'Place order': 'ដាក់ការកុម្មង់',
  'Gift options': 'ជម្រើសកាដូ', 'Greeting card': 'កាតជូនពរ', 'No card': 'គ្មានកាត', 'Khmer card': 'កាតភាសាខ្មែរ', 'English card': 'កាតភាសាអង់គ្លេស', 'Your message': 'សាររបស់អ្នក',
  'Scan to pay with any Bakong / KHQR bank app': 'ស្កេនដើម្បីបង់ប្រាក់ជាមួយកម្មវិធីធនាគារ KHQR', 'I have paid': 'ខ្ញុំបានបង់ប្រាក់ហើយ', 'Pay later': 'បង់ពេលក្រោយ',
  'Thank you for your order!': 'សូមអរគុណសម្រាប់ការកុម្មង់!', 'My orders': 'ការកុម្មង់របស់ខ្ញុំ', 'Order': 'ការកុម្មង់', 'Orders': 'ការកុម្មង់', 'Track order': 'តាមដានការកុម្មង់',
  'Invoice': 'វិក្កយបត្រ', 'Reorder': 'កុម្មង់ម្ដងទៀត', 'Cancel order': 'បោះបង់ការកុម្មង់', 'Request return': 'ស្នើសុំត្រឡប់ទំនិញ', 'Write a review': 'សរសេរការវាយតម្លៃ', 'Rating': 'ពិន្ទុ',
  'Photo': 'រូបថត', 'Placed': 'បានដាក់', 'Accepted': 'បានទទួល', 'Packed': 'បានវេចខ្ចប់', 'Shipped': 'កំពុងដឹក', 'Delivered': 'បានដឹកដល់', 'Cancelled': 'បានបោះបង់',
  'Returns': 'ការត្រឡប់ទំនិញ', 'My returns': 'ការត្រឡប់ទំនិញរបស់ខ្ញុំ', 'Addresses': 'អាសយដ្ឋាន', 'My addresses': 'អាសយដ្ឋានរបស់ខ្ញុំ', 'Profile': 'ប្រវត្តិរូប', 'My account': 'គណនីរបស់ខ្ញុំ',
  'Chat with us': 'ជជែកជាមួយយើង', 'Chat': 'ជជែក', 'Type a message…': 'វាយសារ…', 'Send': 'ផ្ញើ', 'FAQ': 'សំណួរញឹកញាប់', 'Terms': 'លក្ខខណ្ឌ', 'Policies': 'គោលការណ៍',
  'Verify your account': 'ផ្ទៀងផ្ទាត់គណនីរបស់អ្នក', 'Verification code': 'លេខកូដផ្ទៀងផ្ទាត់', 'Verify': 'ផ្ទៀងផ្ទាត់', 'Send code again': 'ផ្ញើលេខកូដម្ដងទៀត',
  'Please verify your email or phone to place orders.': 'សូមផ្ទៀងផ្ទាត់អ៊ីមែល ឬលេខទូរស័ព្ទ ដើម្បីកុម្មង់។', 'Balance': 'សមតុល្យ', 'worth': 'ស្មើនឹង', 'History': 'ប្រវត្តិ',
  'Sign in to continue': 'ចូលដើម្បីបន្ត', 'Track your orders and save addresses': 'តាមដានការកុម្មង់ និងរក្សាទុកអាសយដ្ឋាន', 'Contact': 'ទំនាក់ទំនង', 'Help': 'ជំនួយ',
  'Recipient': 'អ្នកទទួល', 'Province': 'ខេត្ត/ក្រុង', 'Address': 'អាសយដ្ឋាន', 'Label': 'ស្លាក', 'Default': 'លំនាំដើម', 'Set as default': 'កំណត់ជាលំនាំដើម',
  'Notify me by email': 'ជូនដំណឹងតាមអ៊ីមែល', 'Notify me on Telegram': 'ជូនដំណឹងតាម Telegram', 'Two-step sign-in': 'ការចូលពីរជំហាន', 'Change password': 'ប្ដូរពាក្យសម្ងាត់',
  'Current password': 'ពាក្យសម្ងាត់បច្ចុប្បន្ន', 'New password': 'ពាក្យសម្ងាត់ថ្មី', 'Happy Khmer New Year!': 'សួស្តីឆ្នាំថ្មី!',
  /* staff */
  'Dashboard': 'ផ្ទាំងគ្រប់គ្រង', 'Products': 'ផលិតផល', 'Inventory': 'ស្តុកទំនិញ', 'POS': 'លក់នៅហាង', 'Approvals': 'ការអនុម័ត', 'Reports': 'របាយការណ៍', 'Settings': 'ការកំណត់',
  'Users': 'អ្នកប្រើប្រាស់', 'Roles & permissions': 'តួនាទី និងសិទ្ធិ', 'Customers': 'អតិថិជន', 'Suppliers': 'អ្នកផ្គត់ផ្គង់', 'Purchase orders': 'បញ្ជាទិញ', 'Deliveries': 'ការដឹកជញ្ជូន',
  'Couriers': 'អ្នកដឹកជញ្ជូន', 'Coupons': 'គូប៉ុង', 'Sales forecast': 'ការព្យាករណ៍ការលក់', 'Commission': 'កម្រៃជើងសារ', 'Cash closing': 'បិទបញ្ជីសាច់ប្រាក់', 'Stock requests': 'សំណើស្តុក',
  'Stock adjustments': 'ការកែតម្រូវស្តុក', 'Audit trail': 'កំណត់ហេតុសវនកម្ម', 'Backup & restore': 'បម្រុងទុក និងស្ដារ', 'System health': 'សុខភាពប្រព័ន្ធ', 'Security center': 'មជ្ឈមណ្ឌលសុវត្ថិភាព',
  'Season mode': 'របៀបរដូវបុណ្យ', 'Design & theme': 'រចនា និងរូបរាង', 'Save design': 'រក្សាទុករចនា', 'Integrations': 'ការភ្ជាប់ប្រព័ន្ធ', 'Content': 'មាតិកា', 'Master data': 'ទិន្នន័យមូលដ្ឋាន', 'Approve': 'អនុម័ត', 'Reject': 'បដិសេធ', 'Assign': 'ចាត់តាំង',
  'Administration': 'រដ្ឋបាល', 'Catalogue & stock': 'កាតាឡុក និងស្តុក', 'Sales': 'ការលក់', 'Insight': 'ការវិភាគ', 'Me': 'ខ្ញុំ',
};

export const lang = () => {
  try { return localStorage.getItem(KEY) || document.documentElement.dataset.defaultLang || 'en'; } catch { return 'en'; }
};

export function setLang(l) {
  try { localStorage.setItem(KEY, l); } catch { /* private mode */ }
  document.documentElement.lang = l;
}

/** t('Add to cart') -> Khmer when Khmer is chosen. {name} placeholders are filled from vars. */
export function t(text, vars) {
  let s = lang() === 'km' ? (KM[text] ?? text) : text;
  if (vars) for (const [k, v] of Object.entries(vars)) s = s.replaceAll(`{${k}}`, v);
  return s;
}

/** pick the Khmer or English field of a record: L(p, 'name') -> p.name_km or p.name */
export const L = (row, field) => (lang() === 'km' && row?.[field + '_km']) || row?.[field] || '';
