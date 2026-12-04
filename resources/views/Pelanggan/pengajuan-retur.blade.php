@extends('tata-letak.pelanggan')

@section('title', 'Ajukan Retur - Zyh Corner')

@section('breadcrumb')
    <a href="#">Akun</a>
    <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
    <span style="color: #00b207;">Ajukan Retur</span>
@endsection

@section('styles')
    <!-- Load PurpleAdmin CSS and Icons -->
    <link rel="stylesheet" href="{{ asset('PurpleAdmin/assets/vendors/mdi/css/materialdesignicons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('PurpleAdmin/assets/vendors/css/vendor.bundle.base.css') }}">
    <link rel="stylesheet" href="{{ asset('PurpleAdmin/assets/css/style.css') }}">


@endsection

@section('content')
    <div class="return-wrapper">

        <!-- Page Header -->
        <h1 class="return-title">Ajukan Retur {{ $order->order_number }}</h1>
        <p class="return-subtitle">Ajukan retur untuk produk yang sudah diterima</p>
        <p class="return-deadline">Batas pengajuan retur: 24 jam setelah pesanan diterima</p>

        <form id="returnForm" onsubmit="submitReturnOrder(event)">

            <!-- Main Content: Reason + Upload Photo -->
            <div class="return-content">

                <!-- Left: Reason for Return -->
                <div class="reason-section">
                    <div class="section-header">ALASAN RETUR</div>

                    <div class="reason-options">
                        <div class="reason-option selected" onclick="selectReason(this, 'doesnt_match')">
                            <input type="radio" name="reason" id="reason_match" value="Doesn't match the picture"
                                checked>
                            <label for="reason_match">Tidak sesuai dengan foto</label>
                        </div>
                        <div class="reason-option" onclick="selectReason(this, 'disabled')">
                            <input type="radio" name="reason" id="reason_disabled" value="Disabled">
                            <label for="reason_disabled">Produk rusak</label>
                        </div>
                        <div class="reason-option" onclick="selectReason(this, 'wrong')">
                            <input type="radio" name="reason" id="reason_wrong" value="Wrong product">
                            <label for="reason_wrong">Produk salah</label>
                        </div>
                        <div class="reason-option" onclick="selectReason(this, 'others')">
                            <input type="radio" name="reason" id="reason_others" value="Others">
                            <label for="reason_others">Lainnya</label>
                        </div>
                    </div>

                    <textarea class="describe-textarea" name="description" id="returnDescription" placeholder="Jelaskan kendalanya..."></textarea>
                </div>

                <!-- Right: Upload Photo -->
                <div class="upload-photo-section">
                    <div class="section-header">UNGGAH FOTO</div>

                    <div class="upload-section">
                        <label class="upload-area" id="uploadArea" for="returnPhotoInput" style="cursor: pointer; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-cloud-arrow-up upload-icon" id="uploadIcon"></i>
                            <div class="upload-title" id="uploadTitle">Unggah Foto</div>
                            <div class="upload-hint" id="uploadHint">Seret foto produk ke sini atau pilih berkas untuk diunggah</div>
                            <img id="uploadPreview" class="upload-preview" style="display: none; max-width: 100%; max-height: 180px; object-fit: contain;" alt="Pratinjau foto produk">
                        </label>

                        <input type="file" id="returnPhotoInput" name="photo" accept="image/*" style="display: none;"
                            onchange="handlePhotoUpload(this)">

                        <div id="fileInfoArea" class="mt-2 text-center" style="display: none;">
                            <span id="fileNameBadge" class="badge bg-light text-dark border me-2" style="font-size: 13px; font-weight: 500;"></span>
                            <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2" style="font-size: 12px; border-radius: 6px;" onclick="removeSelectedPhoto(event)">
                                <i class="fa-solid fa-trash-can me-1"></i> Hapus Foto
                            </button>
                        </div>

                        <label for="returnPhotoInput" class="btn-choose-photo text-center d-inline-block" id="btnChoosePhoto" style="margin-top: 10px; cursor: pointer;">Pilih Foto</label>
                    </div>
                </div>

            </div>

            <!-- Return Method -->
            <div class="return-method-section">
                <div class="section-header">METODE RETUR</div>

                <div class="method-options">
                    <div class="method-option selected" onclick="selectMethod(this)">
                        <input type="radio" name="return_method" id="method_delivery" value="Send to Store With Delivery"
                            checked>
                        <label for="method_delivery">Kirim ke Toko melalui Kurir</label>
                    </div>
                    <div class="method-option" onclick="selectMethod(this)">
                        <input type="radio" name="return_method" id="method_self" value="Send Yourself">
                        <label for="method_self">Antar Sendiri ke Toko</label>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="return-actions">
                <button type="button" class="btn-save-draft" onclick="saveDraft()">Simpan Draf</button>
                <button type="submit" class="btn-submit-return" id="btnSubmitReturn">Kirim Pengajuan Retur</button>
            </div>

        </form>

    </div>

    <script>
        window.returnOrderConfig = {
            orderId: '{{ $order->id }}',
            orderNumber: '{{ $order->order_number }}',
            returnSubmitRoute: "{{ route('order.return.submit', $order->id) }}",
            orderDetailRoute: "{{ route('order.detail', $order->id) }}",
            csrfToken: "{{ csrf_token() }}"
        };
    </script>
@endsection
