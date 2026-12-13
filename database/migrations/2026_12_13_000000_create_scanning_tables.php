<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fg_models', function (Blueprint $table) {
            $table->id();
            $table->string('fg_code', 8)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('personnel', function (Blueprint $table) {
            $table->id();
            $table->string('type', 2);          // 00 = operator, 01 = PIC
            $table->string('id_no', 50);
            $table->string('name', 100);
            $table->timestamps();
            $table->unique(['type', 'id_no']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->string('station_ip', 45);
            // Filled while the batch is open. Unique, so a station can only have one.
            $table->string('open_station', 45)->nullable()->unique();
            $table->string('operator_no', 50)->index();
            $table->string('operator_name', 100);
            $table->string('invoice_no', 50)->nullable();
            $table->json('models')->nullable();  // ordered [{fg_code, name}]
            $table->unsignedInteger('current_index')->default(0);
            $table->unsignedTinyInteger('current_step')->default(0);
            $table->json('partial')->nullable(); // values accepted for the current set
            $table->string('status', 20);        // setup, scanning, locked, completed, mismatch, cancelled
            $table->json('mismatch')->nullable();
            $table->unsignedBigInteger('last_scan_ms')->default(0);
            $table->string('cancelled_by', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('scan_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained();
            $table->unsignedInteger('sequence');
            $table->string('invoice_no', 50)->index();
            $table->string('fg_code', 8)->index();   // expected code
            $table->string('model_name', 100);
            $table->string('box_value')->nullable();
            $table->string('pallet_value')->nullable();
            $table->string('shipping_value')->nullable();
            $table->string('result', 8)->index();    // PASS or MISMATCH
            $table->string('mismatch_label', 50)->nullable();
            $table->string('operator_no', 50);
            $table->string('operator_name', 100);
            $table->string('pic_no', 50)->nullable();
            $table->string('pic_name', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->string('station_ip', 45);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_records');
        Schema::dropIfExists('batches');
        Schema::dropIfExists('personnel');
        Schema::dropIfExists('fg_models');
    }
};
