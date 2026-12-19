<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Khmer New Year Decoration Accessories shop.
 * Money is stored in USD (decimal 12,2); KHR is shown using settings.exchange_rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ---------------- access ---------------- */
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 30)->unique();
            $t->string('label');
            $t->string('label_km')->nullable();
            $t->boolean('is_system')->default(true);
            $t->json('permissions')->nullable();              // { module: ["view","add","edit","delete","export"] }
            $t->timestamps();
        });

        Schema::create('verification_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('target');                              // email or phone the code was sent to
            $t->enum('purpose', ['verify', 'reset', 'login']);
            $t->string('code_hash');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
            $t->index(['target', 'purpose']);
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 30);
            $t->string('entity', 60);
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('description')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['entity', 'entity_id']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 40);
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('link')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'read_at']);
        });

        /* ---------------- master data ---------------- */
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('name_km')->nullable();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('image')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('country')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('short', 12);
            $t->timestamps();
        });
        Schema::create('delivery_zones', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->decimal('base_fee', 12, 2)->default(0);
            $t->string('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('provinces', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('name_km')->nullable();
            $t->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('delivery_fee', 12, 2)->nullable();      // null = use the zone's base fee
            $t->unsignedTinyInteger('delivery_days')->default(2);
            $t->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();                     // cash, khqr, aba, wing, cod
            $t->string('name');
            $t->string('name_km')->nullable();
            $t->boolean('is_online')->default(false);
            $t->boolean('pos')->default(false);                   // usable at the POS counter
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('couriers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('company')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('tracking_url')->nullable();               // https://example.com/track/{code}
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        /* ---------------- catalogue ---------------- */
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('name_km')->nullable();
            $t->text('description')->nullable();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $t->json('images')->nullable();                       // ["/uploads/a.jpg", ...]
            $t->boolean('is_kny_special')->default(false);
            $t->enum('status', ['pending', 'active', 'rejected', 'inactive'])->default('pending');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes();
            $t->timestamps();
            $t->index(['status', 'is_kny_special']);
        });
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('size', 40)->nullable();
            $t->string('color', 40)->nullable();
            $t->string('sku', 60)->unique();
            $t->string('barcode', 60)->nullable()->unique();
            $t->decimal('cost_price', 12, 2)->default(0);
            $t->decimal('price', 12, 2);
            $t->decimal('sale_price', 12, 2)->nullable();          // approved discount price
            $t->integer('stock')->default(0);
            $t->unsignedInteger('reorder_point')->default(5);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        /* ---------------- inventory ---------------- */
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->string('type', 20);                               // initial, purchase, sale, pos, return, cancel, adjust
            $t->integer('quantity');                              // signed (+ in, - out)
            $t->integer('balance_after');
            $t->string('ref_type', 30)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['ref_type', 'ref_id']);
        });
        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->enum('reason', ['damaged', 'lost', 'count', 'found', 'other']);
            $t->integer('system_qty');
            $t->integer('quantity_change');                       // signed
            $t->string('note')->nullable();
            $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('stock_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->unsignedInteger('quantity');
            $t->string('note')->nullable();
            $t->enum('status', ['pending', 'approved', 'ordered', 'rejected'])->default('pending');
            $t->string('decision_note')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        /* ---------------- suppliers & purchasing ---------------- */
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('contact_person')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('notes')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('po_number', 30)->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->enum('status', ['draft', 'ordered', 'partial', 'received', 'cancelled'])->default('draft');
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->decimal('total', 12, 2)->default(0);
            $t->decimal('paid_amount', 12, 2)->default(0);
            $t->string('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants');
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('received_qty')->default(0);
            $t->decimal('unit_cost', 12, 2);
            $t->decimal('line_total', 12, 2);
        });

        /* ---------------- promotions ---------------- */
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->enum('type', ['percent', 'fixed']);
            $t->decimal('value', 12, 2);
            $t->decimal('min_order', 12, 2)->default(0);
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('used_count')->default(0);
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('promotions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->enum('type', ['season', 'flash', 'bundle']);
            $t->enum('discount_type', ['percent', 'fixed']);
            $t->decimal('value', 12, 2);
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();   // season: limit to a category
            $t->json('product_ids')->nullable();                                       // flash: these products; bundle: all of these
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        /* ---------------- customers ---------------- */
        Schema::create('addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('label', 40)->default('Home');
            $t->string('recipient');
            $t->string('phone', 30);
            $t->foreignId('province_id')->constrained();
            $t->string('address_line');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('wishlists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'product_id']);
        });
        Schema::create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->unsignedInteger('quantity');
            $t->timestamps();
            $t->unique(['user_id', 'variant_id']);
        });
        Schema::create('loyalty_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->integer('points');                                // signed
            $t->enum('reason', ['earn', 'redeem', 'refund', 'adjust']);
            $t->unsignedBigInteger('order_id')->nullable();
            $t->string('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        /* ---------------- sales ---------------- */
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('order_no', 30)->unique();
            $t->enum('channel', ['online', 'pos']);
            $t->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone', 30)->nullable();
            $t->foreignId('province_id')->nullable()->constrained()->nullOnDelete();
            $t->text('shipping_address')->nullable();
            $t->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $t->enum('status', ['pending', 'accepted', 'packed', 'shipped', 'delivered', 'completed', 'cancelled', 'returned'])->default('pending');
            $t->enum('payment_status', ['unpaid', 'pending', 'partial', 'paid', 'refunded'])->default('unpaid');
            $t->string('payment_method', 20)->nullable();
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('promo_discount', 12, 2)->default(0);
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $t->string('coupon_code', 30)->nullable();
            $t->decimal('coupon_discount', 12, 2)->default(0);
            $t->decimal('manual_discount', 12, 2)->default(0);     // POS discount
            $t->unsignedInteger('points_used')->default(0);
            $t->decimal('points_discount', 12, 2)->default(0);
            $t->decimal('delivery_fee', 12, 2)->default(0);
            $t->boolean('gift_wrap')->default(false);
            $t->decimal('gift_wrap_fee', 12, 2)->default(0);
            $t->enum('greeting_card', ['none', 'km', 'en'])->default('none');
            $t->string('greeting_message', 300)->nullable();
            $t->decimal('tax_amount', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->decimal('cost_total', 12, 2)->default(0);
            $t->unsignedInteger('points_earned')->default(0);
            $t->string('note')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('packed_at')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('product_name');
            $t->string('variant_name')->nullable();
            $t->string('sku', 60)->nullable();
            $t->unsignedInteger('quantity');
            $t->decimal('unit_price', 12, 2);                     // after promotions
            $t->decimal('list_price', 12, 2);                     // before promotions
            $t->decimal('unit_cost', 12, 2)->default(0);
            $t->decimal('line_total', 12, 2);
            $t->unsignedInteger('returned_qty')->default(0);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->string('payment_no', 30)->unique();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('method', 20);
            $t->enum('kind', ['payment', 'refund'])->default('payment');
            $t->decimal('amount', 12, 2);
            $t->enum('status', ['pending', 'paid', 'failed'])->default('pending');
            $t->string('reference')->nullable();                  // QR / bank transaction id
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('invoice_no', 30)->unique();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('total', 12, 2);
            $t->timestamp('issued_at')->useCurrent();
            $t->timestamps();
        });
        Schema::create('deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('delivery_no', 30)->unique();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('courier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('tracking_no', 60)->nullable();
            $t->decimal('fee', 12, 2)->default(0);
            $t->enum('status', ['pending', 'picked_up', 'in_transit', 'delivered', 'failed', 'returned'])->default('pending');
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_no', 30)->unique();
            $t->enum('kind', ['return', 'cancel']);
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('quantity')->default(0);
            $t->string('reason');
            $t->string('photo')->nullable();
            $t->enum('status', ['requested', 'received', 'refund_requested', 'refunded', 'rejected'])->default('requested');
            $t->decimal('refund_amount', 12, 2)->default(0);
            $t->string('staff_note')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('rating');
            $t->text('comment')->nullable();
            $t->string('photo')->nullable();
            $t->enum('status', ['visible', 'hidden'])->default('visible');
            $t->timestamps();
            $t->unique(['product_id', 'user_id']);
        });
        Schema::create('cash_closings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $t->date('date');
            $t->decimal('opening_float', 12, 2)->default(0);
            $t->decimal('cash_sales', 12, 2)->default(0);
            $t->decimal('expected_cash', 12, 2)->default(0);
            $t->decimal('counted_cash', 12, 2);
            $t->decimal('difference', 12, 2);
            $t->string('note')->nullable();
            $t->timestamps();
            $t->unique(['seller_id', 'date']);
        });

        /* ---------------- workflow, chat, content ---------------- */
        Schema::create('approvals', function (Blueprint $t) {
            $t->id();
            $t->enum('type', ['product', 'price_change', 'discount', 'refund', 'stock_adjustment']);
            $t->unsignedBigInteger('ref_id');
            $t->string('summary');
            $t->json('payload')->nullable();
            $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('decision_reason')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'type']);
        });
        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('users')->cascadeOnDelete();   // the conversation
            $t->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $t->text('body');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['client_id', 'id']);
        });
        Schema::create('contents', function (Blueprint $t) {
            $t->id();
            $t->enum('type', ['banner', 'announcement', 'faq', 'terms', 'policy']);
            $t->string('title');
            $t->string('title_km')->nullable();
            $t->text('body')->nullable();
            $t->text('body_km')->nullable();
            $t->string('image')->nullable();
            $t->string('link')->nullable();
            $t->boolean('season_only')->default(false);           // banner shown only in Khmer New Year mode
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['contents', 'messages', 'approvals', 'cash_closings', 'reviews', 'returns', 'deliveries', 'invoices', 'payments', 'order_items', 'orders',
            'loyalty_points', 'cart_items', 'wishlists', 'addresses', 'promotions', 'coupons', 'purchase_items', 'purchase_orders', 'suppliers',
            'stock_requests', 'stock_adjustments', 'stock_movements', 'product_variants', 'products', 'couriers', 'payment_methods', 'provinces',
            'delivery_zones', 'units', 'brands', 'categories', 'notifications', 'audit_logs', 'settings', 'verification_codes', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
