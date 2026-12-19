<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Approvals;
use App\Support\Orders;
use App\Support\Perm;
use App\Support\Pricing;
use App\Support\Settings;
use App\Support\Stock;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo shop: staff + clients, master data, ~60 decoration variants, promotions, content, and sales history
 * for the 2024, 2025 and 2026 New Year seasons (so the forecast and the "vs last New Year" comparison have data).
 * Orders are created through the real Pricing / Orders / Stock services, with the clock moved back in time.
 */
class DatabaseSeeder extends Seeder
{
    private array $variants = [];

    private Carbon $today;

    public function run(): void
    {
        mt_srand(2026);
        $this->today = Carbon::now()->startOfMinute();
        Settings::set('mail_enabled', '0');                         // no e-mails while seeding

        $this->roles();
        $u = $this->users();
        $this->masterData();
        $products = $this->catalogue($u['manager']);
        $this->history($u);
        $this->current($u, $products);
        $this->content();

        // history is old news: only the last two days stay unread
        DB::table('notifications')->where('created_at', '<', $this->today->copy()->subDays(2))->update(['read_at' => $this->today]);
        Settings::set('mail_enabled', '1');
        Carbon::setTestNow();
    }

    private function at(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when));
    }

    private function roles(): void
    {
        foreach ([
            [Perm::A, 'Administrator', 'អ្នកគ្រប់គ្រងប្រព័ន្ធ'], [Perm::M, 'Manager', 'អ្នកគ្រប់គ្រង'],
            [Perm::S, 'Seller', 'អ្នកលក់'], [Perm::C, 'Client', 'អតិថិជន'],
        ] as [$name, $label, $km]) {
            DB::table('roles')->insert(['name' => $name, 'label' => $label, 'label_km' => $km, 'is_system' => 1,
                'permissions' => in_array($name, [Perm::A, Perm::C], true) ? null : json_encode(Perm::defaults($name)), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function users(): array
    {
        $this->at('2024-01-05 09:00');
        $mk = fn ($name, $email, $pw, $role, $extra = []) => User::create(['name' => $name, 'email' => $email, 'password' => $pw, 'role' => $role, 'email_verified_at' => now()] + $extra);

        $u = [
            'admin' => $mk('Shop Administrator', 'admin@tosdecor.shop', 'Admin@12345', Perm::A, ['phone' => '012000001']),
            'manager' => $mk('សុខ ដារ៉ា (Sok Dara)', 'manager@tosdecor.shop', 'Manager@12345', Perm::M, ['phone' => '012000002']),
            'seller1' => $mk('ចាន់ ស្រីមុំ (Chan Sreymom)', 'seller1@tosdecor.shop', 'Seller@12345', Perm::S, ['phone' => '012000003']),
            'seller2' => $mk('វ៉ាន់ រិទ្ធី (Vann Rithy)', 'seller2@tosdecor.shop', 'Seller@12345', Perm::S, ['phone' => '012000004', 'commission_rate' => 4]),
        ];
        $clients = [
            ['លឹម សុភា (Lim Sophea)', 'client1@example.com', '012345671', 1], ['កែវ ពិសី (Keo Pisey)', 'client2@example.com', '012345672', 13],
            ['ហេង វុទ្ធី (Heng Vuthy)', 'client3@example.com', '012345673', 15], ['សុខ ណារី (Sok Nary)', 'client4@example.com', '012345674', 11],
            ['ម៉ៅ វិចិត្រ (Mao Vichet)', 'client5@example.com', '012345675', 2],
        ];
        foreach ($clients as $i => [$name, $email, $phone, $prov]) {
            $c = $mk($name, $email, 'Client@12345', Perm::C, ['phone' => $phone, 'phone_verified_at' => now(), 'language' => $i % 2 ? 'km' : 'en']);
            $u['clients'][] = $c;
            $u['client_prov'][$c->id] = $prov;
        }

        return $u;
    }

    private function masterData(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ([['Phnom Penh', 1.50, 'Same or next day'], ['Near provinces', 2.50, '1–2 days'], ['Far provinces', 3.50, '2–3 days'], ['Remote provinces', 4.50, '3–5 days']] as [$n, $fee, $note]) {
            DB::table('delivery_zones')->insert(['name' => $n, 'base_fee' => $fee, 'notes' => $note] + $now);
        }
        $provinces = [
            ['Phnom Penh', 'ភ្នំពេញ', 1, 1], ['Kandal', 'កណ្ដាល', 2, 1], ['Kampong Speu', 'កំពង់ស្ពឺ', 2, 2], ['Takeo', 'តាកែវ', 2, 2], ['Kampot', 'កំពត', 3, 2],
            ['Kep', 'កែប', 3, 2], ['Preah Sihanouk', 'ព្រះសីហនុ', 3, 2], ['Koh Kong', 'កោះកុង', 4, 3], ['Kampong Chhnang', 'កំពង់ឆ្នាំង', 2, 2], ['Pursat', 'ពោធិ៍សាត់', 3, 2],
            ['Battambang', 'បាត់ដំបង', 3, 2], ['Pailin', 'ប៉ៃលិន', 4, 3], ['Banteay Meanchey', 'បន្ទាយមានជ័យ', 3, 3], ['Oddar Meanchey', 'ឧត្ដរមានជ័យ', 4, 4], ['Siem Reap', 'សៀមរាប', 3, 2],
            ['Preah Vihear', 'ព្រះវិហារ', 4, 4], ['Kampong Thom', 'កំពង់ធំ', 3, 2], ['Kampong Cham', 'កំពង់ចាម', 2, 2], ['Tboung Khmum', 'ត្បូងឃ្មុំ', 3, 2], ['Kratie', 'ក្រចេះ', 4, 3],
            ['Stung Treng', 'ស្ទឹងត្រែង', 4, 4], ['Ratanakiri', 'រតនគិរី', 4, 5], ['Mondulkiri', 'មណ្ឌលគិរី', 4, 5], ['Prey Veng', 'ព្រៃវែង', 2, 2], ['Svay Rieng', 'ស្វាយរៀង', 3, 2],
        ];
        foreach ($provinces as [$n, $km, $zone, $days]) {
            DB::table('provinces')->insert(['name' => $n, 'name_km' => $km, 'delivery_zone_id' => $zone, 'delivery_fee' => $n === 'Kandal' ? 2.00 : null, 'delivery_days' => $days] + $now);
        }
        foreach ([
            ['cash', 'Cash', 'សាច់ប្រាក់', 0, 1, 1], ['khqr', 'KHQR (Bakong)', 'KHQR (បាគង)', 1, 1, 2], ['aba', 'ABA PayWay', 'ABA PayWay', 1, 1, 3],
            ['wing', 'Wing', 'វីង', 1, 1, 4], ['cod', 'Cash on delivery', 'បង់ប្រាក់ពេលទទួល', 0, 0, 5],
        ] as [$code, $name, $km, $online, $pos, $sort]) {
            DB::table('payment_methods')->insert(['code' => $code, 'name' => $name, 'name_km' => $km, 'is_online' => $online, 'pos' => $pos, 'active' => 1, 'sort' => $sort] + $now);
        }
        foreach ([['Shop rider', null, '012000010'], ['J&T Express', 'J&T Express Cambodia', '023000111'], ['Virak Buntham Express', 'VET', '023000222']] as [$n, $c, $p]) {
            DB::table('couriers')->insert(['name' => $n, 'company' => $c, 'phone' => $p, 'active' => 1] + $now);
        }
        foreach ([['Piece', 'pcs'], ['Set', 'set'], ['Pack', 'pack'], ['Meter', 'm'], ['Roll', 'roll']] as [$n, $s]) {
            DB::table('units')->insert(['name' => $n, 'short' => $s] + $now);
        }
        foreach ([['Angkor Craft', 'Cambodia'], ['Siem Reap Handmade', 'Cambodia'], ['Lotus Light', 'Cambodia'], ['Mekong Paper Co.', 'Cambodia'], ['Golden Star Import', 'Thailand']] as [$n, $c]) {
            DB::table('brands')->insert(['name' => $n, 'country' => $c] + $now);
        }
        foreach ([
            ['Lanterns & lights', 'គោម និង ភ្លើងតុបតែង'], ['Flags & bunting', 'ទង់ និង ខ្សែទង់'], ['Flowers & garlands', 'ផ្កា និង កម្រងផ្កា'], ['Sand stupa & ceremony', 'ភ្នំខ្សាច់ និង ពិធី'],
            ['Banners & signs', 'បដា និង ស្លាកសញ្ញា'], ['Offerings & incense', 'គ្រឿងបូជា និង ធូប'], ['Traditional games', 'ល្បែងប្រជាប្រិយ'], ['Gifts & krama', 'កាដូ និង ក្រមា'],
        ] as $i => [$n, $km]) {
            DB::table('categories')->insert(['name' => $n, 'name_km' => $km, 'sort' => $i + 1] + $now);
        }
        foreach ([
            ['Angkor Craft Supply', 'Mr. Sam Oeun', '011222333', 'sales@angkorcraft.example', 'Siem Reap'],
            ['Phnom Penh Paper & Print', 'Ms. Chea Lida', '012888999', 'order@pppaper.example', 'Russey Keo, Phnom Penh'],
            ['Golden Star Import', 'Mr. Somchai', '+66 81 000 1111', 'export@goldenstar.example', 'Bangkok, Thailand'],
        ] as [$n, $c, $p, $e, $a]) {
            DB::table('suppliers')->insert(['name' => $n, 'contact_person' => $c, 'phone' => $p, 'email' => $e, 'address' => $a] + $now);
        }
    }

    /** product => [name, name_km, category, brand, unit, image, special, description, variants[[size, color, cost, price, reorder]]] */
    private function catalogue(User $by): array
    {
        $P = [
            ['Paper lantern', 'គោមក្រដាស', 1, 4, 1, ['lantern-red', 'lantern-gold', 'lantern-green'], 1, 'Round folding paper lantern with gold caps and tassels. Hangs indoors or under the roof.', [['30 cm', 'Red', 1.20, 2.90, 20], ['30 cm', 'Gold', 1.20, 2.90, 20], ['45 cm', 'Red', 1.90, 4.50, 15], ['45 cm', 'Green', 1.90, 4.50, 10]]],
            ['LED string lights', 'ភ្លើងខ្សែ LED', 1, 3, 5, ['lights-warm', 'lights-multi'], 0, 'Plug-in fairy lights with 8 flashing modes. Safe low-voltage adapter.', [['5 m', 'Warm white', 2.10, 4.90, 15], ['10 m', 'Warm white', 3.60, 7.90, 12], ['10 m', 'Multicolour', 3.60, 7.90, 12]]],
            ['Star lantern', 'គោមផ្កាយ', 1, 5, 1, ['star-lantern'], 1, 'Five-point star lantern with a built-in LED; a favourite for Sangkran nights.', [['40 cm', 'Gold', 2.80, 6.50, 10], ['60 cm', 'Gold', 4.10, 9.50, 8]]],
            ['Five-colour flag garland', 'ខ្សែទង់ប្រាំពណ៌', 2, 1, 4, ['flag-five'], 1, 'Traditional five-colour Buddhist flags on a strong cord for pagodas, gates and homes.', [['10 m', null, 1.00, 2.50, 30], ['20 m', null, 1.80, 4.50, 20]]],
            ['Triangle bunting', 'ខ្សែទង់ត្រីកោណ', 2, 4, 4, ['bunting'], 0, 'Colourful triangle flags for shop fronts and parties.', [['10 m', 'Mixed', 0.80, 1.90, 25]]],
            ['Artificial jasmine garland', 'កម្រងផ្កាម្លិះសិប្បនិម្មិត', 3, 2, 1, ['jasmine-garland'], 1, 'Long-lasting jasmine garland for offerings, doors and altars. Re-usable every year.', [['1 m', 'White', 0.90, 2.20, 25], ['2 m', 'White', 1.60, 3.90, 15]]],
            ['Marigold garland', 'កម្រងផ្កាដាវរឿង', 3, 2, 1, ['marigold-garland'], 0, 'Bright orange marigold garland, silk flowers.', [['1.5 m', 'Orange', 1.10, 2.70, 20]]],
            ['Lotus decoration', 'ផ្កាឈូកតុបតែង', 3, 2, 1, ['lotus'], 1, 'Hand-folded fabric lotus for the altar and the New Year table.', [['Small', 'Pink', 0.70, 1.80, 20], ['Large', 'Pink', 1.40, 3.40, 10]]],
            ['Sand stupa kit', 'ឈុតភ្នំខ្សាច់', 4, 1, 2, ['sand-stupa'], 1, 'Build a Phnom Khsach at home or at the pagoda: mould, five-colour flags and a centre flag.', [['Family kit', null, 3.20, 7.50, 10], ['Pagoda kit', null, 6.50, 14.90, 6]]],
            ['Ceremonial umbrella', 'ឆត្រ', 4, 1, 1, ['umbrella'], 0, 'Three-tier ceremonial umbrella (chhatra) for the sand stupa and processions.', [['80 cm', 'Red & gold', 4.50, 9.90, 6]]],
            ['"Happy New Year" banner', 'បដា សួស្តីឆ្នាំថ្មី', 5, 4, 1, ['banner-red', 'banner-blue'], 1, 'Printed cloth banner with Khmer and English greeting, ready to hang.', [['1 × 0.6 m', 'Red', 2.00, 4.90, 15], ['2 × 1 m', 'Red', 3.80, 8.90, 10], ['2 × 1 m', 'Blue', 3.80, 8.90, 8]]],
            ['Bay sei offering stand', 'បាយសី', 6, 2, 1, ['offering'], 1, 'Banana-leaf style offering stand in long-lasting material, for welcoming the New Year angel.', [['5 tiers', null, 3.50, 7.90, 8], ['7 tiers', null, 5.20, 11.50, 6]]],
            ['Incense & candle set', 'ឈុតធូប និង ទៀន', 6, 5, 2, ['incense'], 0, 'Sandalwood incense sticks with two candles, enough for the three days of Sangkran.', [['Standard', null, 0.90, 2.20, 30]]],
            ['Chol chhoung ball', 'កូនឈូង', 7, 2, 1, ['chol-chhoung'], 1, 'Soft krama ball with tail for the traditional chol chhoung throwing game.', [['Standard', 'Red', 0.80, 2.00, 20]]],
            ['Angkunh seed set', 'គ្រាប់អង្គុញ', 7, 1, 3, ['angkunh'], 0, 'Set of 20 angkunh seeds for the classic New Year game.', [['20 seeds', null, 0.60, 1.50, 15]]],
            ['Water blaster', 'កាំភ្លើងបាញ់ទឹក', 7, 5, 1, ['water-blaster'], 0, 'Pump-action water blaster for New Year water play.', [['Small', 'Orange', 1.50, 3.50, 15], ['Large', 'Orange', 2.90, 6.50, 10]]],
            ['Party balloons', 'បាឡុង', 7, 5, 3, ['balloons'], 0, 'Pack of 30 metallic and pastel balloons.', [['30 pcs', 'Mixed', 0.90, 2.40, 20]]],
            ['Krama gift scarf', 'ក្រមាកាដូ', 8, 2, 1, ['krama'], 1, 'Hand-woven cotton krama — the classic New Year gift for elders.', [['Standard', 'Red', 2.20, 5.50, 12], ['Standard', 'Blue', 2.20, 5.50, 10], ['Silk', 'Red', 6.00, 13.90, 6]]],
            ['New Year gift box', 'ប្រអប់កាដូឆ្នាំថ្មី', 8, 4, 1, ['gift-box'], 1, 'Gift box with ribbon and a Khmer greeting; fits a krama or sweets.', [['Medium', 'Red', 0.80, 2.20, 20], ['Large', 'Red', 1.20, 3.20, 15]]],
        ];

        $this->at('2024-03-01 08:00');
        $ids = [];
        foreach ($P as $pi => [$name, $km, $cat, $brand, $unit, $imgs, $special, $desc, $vars]) {
            $pid = DB::table('products')->insertGetId([
                'name' => $name, 'name_km' => $km, 'description' => $desc, 'category_id' => $cat, 'brand_id' => $brand, 'unit_id' => $unit,
                'images' => json_encode(array_map(fn ($i) => "/img/products/{$i}.svg", $imgs)), 'is_kny_special' => $special, 'status' => 'active',
                'created_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[] = $pid;
            foreach ($vars as $vi => [$size, $color, $cost, $price, $reorder]) {
                $sku = sprintf('KNY-%02d%02d', $pi + 1, $vi + 1);
                $vid = DB::table('product_variants')->insertGetId([
                    'product_id' => $pid, 'size' => $size, 'color' => $color, 'sku' => $sku, 'barcode' => '885'.str_pad((string) (100000 + ($pi + 1) * 100 + $vi + 1), 9, '0', STR_PAD_LEFT).'0',
                    'cost_price' => $cost, 'price' => $price, 'stock' => 0, 'reorder_point' => $reorder, 'active' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->variants[$vid] = ['popularity' => $special ? 3 : 1.5, 'price' => $price];
            }
        }

        return $ids;
    }

    /** a purchase order that is received in full */
    private function restock(User $by, string $date, array $lines, int $supplier): void
    {
        $this->at($date.' 09:00');
        DB::transaction(function () use ($by, $lines, $supplier) {
            $poNo = \App\Support\Numbers::next('PO');
            $po = DB::table('purchase_orders')->insertGetId(['po_number' => $poNo, 'supplier_id' => $supplier, 'status' => 'received', 'order_date' => now()->subDays(7)->toDateString(),
                'expected_date' => now()->toDateString(), 'created_by' => $by->id, 'created_at' => now()->subDays(7), 'updated_at' => now()]);
            $total = 0;
            foreach ($lines as $vid => $qty) {
                $cost = (float) DB::table('product_variants')->where('id', $vid)->value('cost_price');
                DB::table('purchase_items')->insert(['purchase_order_id' => $po, 'variant_id' => $vid, 'quantity' => $qty, 'received_qty' => $qty, 'unit_cost' => $cost, 'line_total' => $qty * $cost]);
                Stock::move($vid, $qty, 'purchase', 'purchase_order', $po, $poNo, $by);
                $total += $qty * $cost;
            }
            DB::table('purchase_orders')->where('id', $po)->update(['total' => $total, 'paid_amount' => $total]);
        });
    }

    private function pickLines(int $max = 4): array
    {
        $ids = array_keys($this->variants);
        $lines = [];
        $n = mt_rand(1, $max);
        for ($i = 0; $i < $n; $i++) {
            $vid = $ids[array_rand($ids)];
            $w = $this->variants[$vid]['popularity'];
            $lines[$vid] = [$vid, max(1, (int) round(mt_rand(1, 3) * $w / 1.5))];
        }

        return array_values($lines);
    }

    /** one sale at a moment in the past */
    private function sale(array $u, string $when, bool $online, string $finalStatus = 'delivered'): ?object
    {
        $this->at($when);
        $lines = array_values(array_filter($this->pickLines(), fn ($l) => DB::table('product_variants')->where('id', $l[0])->value('stock') >= $l[1]));
        if (! $lines) {
            return null;
        }
        $seller = mt_rand(0, 1) ? $u['seller1'] : $u['seller2'];

        return DB::transaction(function () use ($u, $lines, $online, $seller, $finalStatus) {
            if (! $online) {
                $q = Pricing::quote($lines, ['manual_discount' => mt_rand(0, 9) === 0 ? 1 : 0]);
                $o = Orders::create($q, ['channel' => 'pos', 'status' => 'completed', 'seller_id' => $seller->id, 'customer_name' => 'Walk-in customer', 'payment_method' => mt_rand(0, 2) ? 'cash' : 'khqr'], $seller);
                Orders::addPayment($o->id, $o->payment_method, (float) $o->total, 'paid', $seller);

                return $o;
            }
            $client = $u['clients'][array_rand($u['clients'])];
            $prov = $u['client_prov'][$client->id];
            $method = ['khqr', 'aba', 'wing', 'cod'][mt_rand(0, 3)];
            $q = Pricing::quote($lines, ['user_id' => $client->id, 'province_id' => $prov, 'gift_wrap' => mt_rand(0, 4) === 0]);
            $addr = DB::table('addresses')->where('user_id', $client->id)->first();
            $o = Orders::create($q, ['channel' => 'online', 'customer_id' => $client->id, 'customer_name' => $client->name, 'customer_phone' => $client->phone, 'province_id' => $prov,
                'shipping_address' => $addr->address_line.', '.DB::table('provinces')->where('id', $prov)->value('name'), 'payment_method' => $method, 'gift_wrap' => $q['gift_wrap_fee'] > 0,
                'greeting_card' => $q['gift_wrap_fee'] > 0 ? 'km' : 'none', 'greeting_message' => $q['gift_wrap_fee'] > 0 ? 'សូមជូនពរឆ្នាំថ្មី សុខសប្បាយ!' : null], $client);
            if ($method !== 'cod') {
                Orders::addPayment($o->id, $method, (float) $o->total, $finalStatus === 'pending' ? 'pending' : 'paid', $finalStatus === 'pending' ? null : $seller, $method === 'khqr' ? 'BKG'.mt_rand(100000, 999999) : null);
            }
            $steps = ['pending' => [], 'accepted' => ['accepted'], 'packed' => ['accepted', 'packed'], 'shipped' => ['accepted', 'packed', 'shipped'], 'delivered' => ['accepted', 'packed', 'shipped', 'delivered']][$finalStatus];
            foreach ($steps as $i => $step) {
                Carbon::setTestNow(now()->addHours(mt_rand(3, 20)));
                Orders::advance(DB::table('orders')->find($o->id), $step, $seller, $step === 'shipped' ? ['courier_id' => mt_rand(1, 3), 'tracking_no' => 'JT'.mt_rand(10000000, 99999999)] : []);
            }

            return DB::table('orders')->find($o->id);
        });
    }

    private function history(array $u): void
    {
        foreach ($u['clients'] as $i => $c) {
            DB::table('addresses')->insert(['user_id' => $c->id, 'label' => 'Home', 'recipient' => $c->name, 'phone' => $c->phone, 'province_id' => $u['client_prov'][$c->id],
                'address_line' => 'House '.(10 + $i * 7).', Street '.(200 + $i * 13), 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $all = array_keys($this->variants);
        $stock = fn (int $base) => collect($all)->mapWithKeys(fn ($v) => [$v => (int) round($base * $this->variants[$v]['popularity'] / 2)])->all();

        // opening stock, then a big purchase before each season
        $this->restock($u['manager'], '2024-03-08', $stock(70), 1);
        $seasons = [2024 => 38, 2025 => 52, 2026 => 68];
        foreach ($seasons as $year => $orders) {
            if ($year > 2024) {
                $this->restock($u['manager'], "{$year}-03-10", $stock(45 + ($year - 2024) * 20), $year === 2025 ? 2 : 1);
            }
            for ($i = 0; $i < $orders; $i++) {
                $day = min(16, 1 + (int) floor(pow(mt_rand(0, 1000) / 1000, 0.55) * 16));     // busier close to the holiday
                $this->sale($u, sprintf('%d-04-%02d %02d:%02d', $year, $day, mt_rand(8, 19), mt_rand(0, 59)), mt_rand(0, 9) < 6);
            }
        }
        // quiet months between seasons, up to last month
        for ($m = Carbon::parse('2024-05-01'); $m->lt($this->today->copy()->startOfMonth()); $m->addMonth()) {
            if ($m->month === 4) {
                continue;
            }
            for ($i = 0, $n = mt_rand(2, 5); $i < $n; $i++) {
                $this->sale($u, $m->copy()->addDays(mt_rand(0, 26))->setTime(mt_rand(8, 19), mt_rand(0, 59))->toDateTimeString(), mt_rand(0, 1) === 1);
            }
        }
        $this->restock($u['manager'], $this->today->copy()->subDays(30)->toDateString(), array_slice($stock(24), 0, 20, true), 2);
    }

    private function current(array $u, array $products): void
    {
        // the last two weeks: completed sales plus online orders at every step, for the demo
        for ($d = 13; $d >= 1; $d--) {
            for ($i = 0, $n = mt_rand(1, 2); $i < $n; $i++) {
                $this->sale($u, $this->today->copy()->subDays($d)->setTime(mt_rand(9, 18), mt_rand(0, 59))->toDateTimeString(), mt_rand(0, 1) === 1);
            }
        }
        foreach (['delivered', 'shipped', 'packed', 'accepted', 'pending', 'pending'] as $i => $status) {
            $o = $this->sale($u, $this->today->copy()->subHours(30 - $i * 5)->toDateTimeString(), true, $status);
            if ($o && $status === 'pending' && $i === 4) {
                DB::table('orders')->where('id', $o->id)->update(['seller_id' => null]);
            }
        }
        Carbon::setTestNow($this->today);

        // a few variants running low
        foreach (array_slice(array_keys($this->variants), 2, 4) as $vid) {
            $s = (int) DB::table('product_variants')->where('id', $vid)->value('stock');
            $target = mt_rand(1, (int) DB::table('product_variants')->where('id', $vid)->value('reorder_point'));
            if ($s > $target) {
                DB::transaction(fn () => Stock::move($vid, $target - $s, 'adjust', 'seed', null, 'Stock count', $u['manager']));
            }
        }

        // promotions and coupons (dates relative to today, so the demo always has something running)
        $now = ['created_at' => now(), 'updated_at' => now()];
        $t = $this->today;
        $ny = $t->format('m-d') > '04-16' ? $t->year + 1 : $t->year;
        $fmt = fn (Carbon $c) => $c->format('Y-m-d H:i:s');
        DB::table('promotions')->insert([
            ['name' => 'Early-bird lanterns −10%', 'type' => 'season', 'discount_type' => 'percent', 'value' => 10, 'category_id' => 1, 'product_ids' => null, 'starts_at' => $fmt($t->copy()->subDays(6)->startOfDay()), 'ends_at' => $fmt($t->copy()->addDays(40)->endOfDay()), 'active' => 1] + $now,
            ['name' => 'Flash sale: sand stupa kits', 'type' => 'flash', 'discount_type' => 'percent', 'value' => 20, 'category_id' => null, 'product_ids' => json_encode([$products[8]]), 'starts_at' => $fmt($t->copy()->subDay()), 'ends_at' => $fmt($t->copy()->addDays(2)->setTime(20, 0)), 'active' => 1] + $now,
            ['name' => 'Altar bundle: jasmine + lotus + incense', 'type' => 'bundle', 'discount_type' => 'fixed', 'value' => 1.50, 'category_id' => null, 'product_ids' => json_encode([$products[5], $products[7], $products[12]]), 'starts_at' => $fmt($t->copy()->subDays(20)->startOfDay()), 'ends_at' => "{$ny}-04-16 23:59:59", 'active' => 1] + $now,
            ['name' => "Khmer New Year {$ny} −15% on everything", 'type' => 'season', 'discount_type' => 'percent', 'value' => 15, 'category_id' => null, 'product_ids' => null, 'starts_at' => "{$ny}-04-01 00:00:00", 'ends_at' => "{$ny}-04-16 23:59:59", 'active' => 1] + $now,
        ]);
        DB::table('coupons')->insert([
            ['code' => 'SUSDEY10', 'type' => 'percent', 'value' => 10, 'min_order' => 20, 'max_uses' => 500, 'used_count' => 37, 'starts_at' => null, 'ends_at' => "{$ny}-04-16 23:59:59", 'active' => 1] + $now,
            ['code' => 'WELCOME5', 'type' => 'fixed', 'value' => 5, 'min_order' => 25, 'max_uses' => null, 'used_count' => 12, 'starts_at' => null, 'ends_at' => null, 'active' => 1] + $now,
            ['code' => "NY{$ny}", 'type' => 'percent', 'value' => 15, 'min_order' => 30, 'max_uses' => 300, 'used_count' => 0, 'starts_at' => "{$ny}-04-01 00:00:00", 'ends_at' => "{$ny}-04-16 23:59:59", 'active' => 1] + $now,
        ]);

        // reviews from customers who received their orders
        $comments = ['Beautiful colours, my family loved it!', 'ស្អាតណាស់ ដឹកជញ្ជូនលឿន។', 'Good quality for the price.', 'Arrived well packed before Sangkran.', 'Nice, but a bit smaller than I expected.'];
        $bought = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.status', 'delivered')->whereNotNull('o.customer_id')
            ->select('i.product_id', 'o.customer_id', DB::raw('max(o.id) as order_id'))->groupBy('i.product_id', 'o.customer_id')->limit(40)->get();
        foreach ($bought as $b) {
            if (mt_rand(0, 2) === 0) {
                continue;
            }
            DB::table('reviews')->insertOrIgnore(['product_id' => $b->product_id, 'user_id' => $b->customer_id, 'order_id' => $b->order_id, 'rating' => [5, 5, 4, 5, 3][mt_rand(0, 4)], 'comment' => $comments[mt_rand(0, 4)], 'status' => 'visible'] + $now);
        }

        // work waiting for the manager
        $s1 = $u['seller1'];
        $pid = DB::table('products')->insertGetId(['name' => 'Rattan star hanging', 'name_km' => 'ផ្កាយផ្ដៅព្យួរ', 'description' => 'Hand-made rattan star, natural colour.', 'category_id' => 1, 'brand_id' => 2, 'unit_id' => 1,
            'images' => json_encode(['/img/products/star-lantern.svg']), 'is_kny_special' => 1, 'status' => 'pending', 'created_by' => $s1->id] + $now);
        DB::table('product_variants')->insert(['product_id' => $pid, 'size' => '50 cm', 'color' => 'Natural', 'sku' => 'KNY-2001', 'cost_price' => 2.5, 'price' => 6.9, 'stock' => 0, 'reorder_point' => 5, 'active' => 1] + $now);
        Approvals::request('product', $pid, 'New product: Rattan star hanging (1 variant)', [], $s1);
        $v = DB::table('product_variants')->where('sku', 'KNY-0101')->first();
        Approvals::request('price_change', $v->id, "Paper lantern ({$v->sku}): price \${$v->price} → $3.20", ['price' => 3.20, 'old' => (float) $v->price], $u['seller2']);
        $adj = DB::table('stock_adjustments')->insertGetId(['variant_id' => $v->id, 'reason' => 'damaged', 'system_qty' => $v->stock, 'quantity_change' => -3, 'note' => 'Torn during unpacking', 'status' => 'pending', 'requested_by' => $s1->id] + $now);
        Approvals::request('stock_adjustment', $adj, "Paper lantern ({$v->sku}): -3 (damaged)", ['variant_id' => $v->id, 'change' => -3], $s1);
        $low = DB::table('product_variants')->whereColumn('stock', '<=', 'reorder_point')->first();
        if ($low) {
            DB::table('stock_requests')->insert(['variant_id' => $low->id, 'quantity' => 40, 'note' => 'Customers keep asking for this before the season', 'status' => 'pending', 'requested_by' => $s1->id] + $now);
        }

        // a customer chat
        $c = $u['clients'][0];
        foreach ([[$c->id, 'Hello! Do you deliver to Siem Reap before 10 April?', -50], [$s1->id, 'សួស្តី! Yes, Siem Reap takes 2 days with Virak Buntham. Order by 7 April to be safe.', -45], [$c->id, 'Great, thank you. Is the 45 cm red lantern back in stock?', -10]] as [$from, $body, $min]) {
            DB::table('messages')->insert(['client_id' => $c->id, 'sender_id' => $from, 'body' => $body, 'read_at' => $min < -20 ? now() : null, 'created_at' => now()->addMinutes($min), 'updated_at' => now()->addMinutes($min)]);
        }

        // yesterday's cash closing for seller 1
        $yesterday = $this->today->copy()->subDay()->toDateString();
        Carbon::setTestNow($this->today->copy()->subDay()->setTime(18, 30));
        $cash = (float) DB::table('payments')->where('received_by', $s1->id)->where('method', 'cash')->where('status', 'paid')->whereDate('paid_at', $yesterday)->sum('amount');
        DB::table('cash_closings')->insert(['seller_id' => $s1->id, 'date' => $yesterday, 'opening_float' => 50, 'cash_sales' => $cash, 'expected_cash' => 50 + $cash, 'counted_cash' => 50 + $cash, 'difference' => 0, 'note' => null, 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow($this->today);
    }

    private function content(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $rows = [
            ['banner', 'Get your home ready for Khmer New Year 2027', 'រៀបចំផ្ទះសម្រាប់ចូលឆ្នាំខ្មែរ ២០២៧', 'Lanterns, five-colour flags, sand stupa kits and more — delivered to all 25 provinces.', 'គោម ទង់ប្រាំពណ៌ ឈុតភ្នំខ្សាច់ និងច្រើនទៀត ដឹកជញ្ជូនទូទាំង ២៥ ខេត្តក្រុង។', '/img/products/lantern-red.svg', '#/shop?special=1', 0, 1],
            ['banner', 'Free gift wrap with a Khmer greeting card', 'វេចខ្ចប់កាដូ ជាមួយកាតជូនពរ', 'Add gift wrap at checkout and write your wishes in Khmer or English.', 'បន្ថែមការវេចខ្ចប់ពេលទូទាត់ ហើយសរសេរពាក្យជូនពរ។', '/img/products/gift-box.svg', '#/shop?category_id=8', 0, 2],
            ['banner', 'សួស្តីឆ្នាំថ្មី! Happy Khmer New Year', 'សួស្តីឆ្នាំថ្មី', 'Wishing you health, happiness and prosperity. Enjoy our New Year specials.', 'សូមជូនពរឱ្យមានសុខភាពល្អ សុភមង្គល និងវិបុលភាព។', '/img/products/banner-red.svg', '#/specials', 1, 0],
            ['announcement', 'Order early for April delivery', 'កុម្មង់មុន សម្រាប់ដឹកជញ្ជូនខែមេសា', 'Couriers are very busy in the first two weeks of April. Order by 7 April for delivery outside Phnom Penh.', 'អ្នកដឹកជញ្ជូនរវល់ខ្លាំងនៅដើមខែមេសា។ សូមកុម្មង់មុនថ្ងៃទី ៧ មេសា។', null, null, 0, 1],
            ['faq', 'How long does delivery take?', 'ការដឹកជញ្ជូនចំណាយពេលប៉ុន្មាន?', 'Phnom Penh: same or next day. Near provinces: 1–2 days. Far and remote provinces: 2–5 days. The fee is shown at checkout.', 'ភ្នំពេញ៖ ថ្ងៃដដែល ឬថ្ងៃបន្ទាប់។ ខេត្តជិត៖ ១–២ ថ្ងៃ។ ខេត្តឆ្ងាយ៖ ២–៥ ថ្ងៃ។', null, null, 0, 1],
            ['faq', 'Which payment methods can I use?', 'តើខ្ញុំអាចបង់ប្រាក់តាមរបៀបណា?', 'KHQR (any Bakong-member bank app), ABA PayWay, Wing, or cash on delivery.', 'KHQR (កម្មវិធីធនាគារសមាជិកបាគង), ABA PayWay, Wing ឬបង់ប្រាក់ពេលទទួល។', null, null, 0, 2],
            ['faq', 'Can I return an item?', 'តើខ្ញុំអាចប្ដូរឬត្រឡប់ទំនិញបានទេ?', 'Yes — within 7 days of delivery if the item is damaged or not as described. Send a request with a photo from "My orders".', 'បាន — ក្នុងរយៈពេល ៧ ថ្ងៃ ប្រសិនបើទំនិញខូច។ ផ្ញើសំណើជាមួយរូបថតពី "ការកុម្មង់របស់ខ្ញុំ"។', null, null, 0, 3],
            ['faq', 'How do loyalty points work?', 'ពិន្ទុសមាជិកដំណើរការយ៉ាងដូចម្ដេច?', 'You earn 1 point for every $1 you spend. 100 points = $1 off your next order.', 'អ្នកទទួលបាន ១ ពិន្ទុ សម្រាប់រាល់ $1។ ១០០ ពិន្ទុ = បញ្ចុះ $1។', null, null, 0, 4],
            ['terms', 'Terms of sale', 'លក្ខខណ្ឌនៃការលក់', "Prices are in US dollars and include VAT. Riel amounts are shown for convenience at the shop's exchange rate.\nAn order is confirmed when it is accepted by the shop. Online payments must be completed before the order is accepted.\nWe may cancel an order if an item is out of stock; any payment is refunded in full.", 'តម្លៃគិតជាដុល្លារ និងរួមបញ្ចូលអាករ។', null, null, 0, 1],
            ['policy', 'Returns & privacy policy', 'គោលការណ៍ត្រឡប់ទំនិញ និងឯកជនភាព', "Returns: within 7 days of delivery for damaged or wrong items. Refunds go back to the original payment method after the item is received.\nPrivacy: we use your name, phone and address only to deliver your order and send order updates. We never sell your data.", 'ការត្រឡប់ទំនិញ៖ ក្នុងរយៈពេល ៧ ថ្ងៃ។ ឯកជនភាព៖ យើងមិនលក់ទិន្នន័យរបស់អ្នកឡើយ។', null, null, 0, 1],
        ];
        foreach ($rows as [$type, $t, $tk, $b, $bk, $img, $link, $season, $sort]) {
            DB::table('contents')->insert(['type' => $type, 'title' => $t, 'title_km' => $tk, 'body' => $b, 'body_km' => $bk, 'image' => $img, 'link' => $link, 'season_only' => $season, 'sort' => $sort, 'active' => 1] + $now);
        }
    }
}
