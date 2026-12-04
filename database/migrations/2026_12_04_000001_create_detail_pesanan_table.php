<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_pesanan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_id')->constrained('pesanans')->cascadeOnDelete();
            $table->foreignId('id_produk')->nullable()->constrained('produks', 'id_produk')->nullOnDelete();
            $table->string('nama_produk');
            $table->unsignedInteger('jumlah');
            $table->decimal('harga_satuan', 17, 4);
            $table->decimal('harga_asli', 17, 4)->nullable();
            $table->string('teks_kustom', 200)->nullable();
            $table->string('gambar_produk', 2048)->nullable();
            $table->unsignedInteger('urutan');
            $table->unique(['pesanan_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_pesanan');
    }
};
