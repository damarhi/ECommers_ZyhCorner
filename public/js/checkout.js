window.currentShippingCost = 0;

    window.selectShippingOption = function(cardEl) {
        if (!cardEl || cardEl.classList.contains('disabled')) return;
        document.querySelectorAll('.shipping-card-option').forEach(el => el.classList.remove('active'));
        cardEl.classList.add('active');
        const radio = cardEl.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
        
        const costAttr = cardEl.getAttribute('data-cost');
        const cost = costAttr !== null ? parseInt(costAttr, 10) : 0;
        window.currentShippingCost = isNaN(cost) ? 0 : cost;
        window.updateOrderTotalsWithShipping();
    };

    window.selectPaymentMethod = function(method) {
        document.querySelectorAll('.payment-option-item').forEach(el => el.classList.remove('active'));
        const codRadio = document.getElementById('payCod');
        const transferRadio = document.getElementById('payTransfer');
        const qrisRadio = document.getElementById('payQris');
        const danaRadio = document.getElementById('payDana');
        if (method === 'cod' && codRadio) {
            codRadio.checked = true;
            const parent = codRadio.closest('.payment-option-item');
            if (parent) parent.classList.add('active');
        } else if (method === 'transfer' && transferRadio) {
            transferRadio.checked = true;
            const parent = transferRadio.closest('.payment-option-item');
            if (parent) parent.classList.add('active');
        } else if (method === 'qris' && qrisRadio) {
            qrisRadio.checked = true;
            const parent = qrisRadio.closest('.payment-option-item');
            if (parent) parent.classList.add('active');
        } else if (method === 'dana' && danaRadio) {
            danaRadio.checked = true;
            const parent = danaRadio.closest('.payment-option-item');
            if (parent) parent.classList.add('active');
        }
        window.updateOrderTotalsWithShipping();
    };

    window.updateOrderTotalsWithShipping = function() {
        let localCart = JSON.parse(localStorage.getItem('zyh_cart')) || [];
        let subtotalVal = localCart.reduce((sum, item) => sum + (item.price * item.qty), 0);
        const subtotalEl = document.getElementById('summarySubtotal');
        const shippingEl = document.getElementById('summaryShipping');
        const adminFeeLabelEl = document.getElementById('summaryAdminFeeLabel');
        const adminFeeEl = document.getElementById('summaryAdminFee');
        const totalEl = document.getElementById('summaryTotal');
        const estimatedRowEl = document.getElementById('summaryEstimatedTotalRow');
        const estimatedTotalEl = document.getElementById('summaryEstimatedTotal');
        
        if (subtotalEl) {
            subtotalEl.textContent = 'Rp. ' + new Intl.NumberFormat('id-ID').format(subtotalVal);
        }
        
        const cost = window.currentShippingCost !== undefined ? window.currentShippingCost : 0;
        if (shippingEl) {
            if (cost === 0) {
                shippingEl.className = 'value free-badge';
                shippingEl.textContent = 'Gratis';
            } else {
                shippingEl.className = 'value';
                shippingEl.textContent = 'Rp. ' + new Intl.NumberFormat('id-ID').format(cost);
            }
        }

        const qrisRadio = document.getElementById('payQris');
        const danaRadio = document.getElementById('payDana');
        const isQris = !!(qrisRadio && qrisRadio.checked);
        const isDana = !!(danaRadio && danaRadio.checked);
        const baseTotal = subtotalVal + cost;

        let adminFee = 0;
        let adminLabel = 'Biaya Admin';
        if (isQris) {
            adminFee = Math.ceil(baseTotal * 0.007);
            adminLabel = 'Estimasi Admin Midtrans (QRIS ~0,7%)';
        } else if (isDana) {
            adminFee = Math.ceil(baseTotal * 0.017);
            adminLabel = 'Estimasi Admin Midtrans (DANA ~1,7%)';
        }

        if (adminFeeLabelEl) {
            adminFeeLabelEl.textContent = adminLabel;
        }

        if (adminFeeEl) {
            if (adminFee === 0) {
                adminFeeEl.className = 'value free-badge';
                adminFeeEl.textContent = 'Gratis';
            } else {
                adminFeeEl.className = 'value';
                adminFeeEl.textContent = '~Rp. ' + new Intl.NumberFormat('id-ID').format(adminFee);
            }
        }
        
        if (totalEl) {
            totalEl.textContent = 'Rp. ' + new Intl.NumberFormat('id-ID').format(baseTotal);
        }

        if (estimatedRowEl && estimatedTotalEl) {
            if (adminFee > 0) {
                estimatedRowEl.style.display = 'flex';
                estimatedTotalEl.textContent = '~Rp. ' + new Intl.NumberFormat('id-ID').format(baseTotal + adminFee);
            } else {
                estimatedRowEl.style.display = 'none';
            }
        }
    };

    window.refreshShippingRates = function(silent) {
        const btn = document.getElementById('btnRefreshShipping');
        const icon = document.getElementById('refreshShippingIcon');
        const text = document.getElementById('refreshShippingText');
        const areaIdEl = document.getElementById('destinationAreaId');
        const areaInput = document.getElementById('areaSearchInput');

        const destinationAreaId = areaIdEl ? areaIdEl.value.trim() : '';
        const destinationAreaName = areaInput ? areaInput.value.trim() : '';

        if (!silent && !destinationAreaId && !destinationAreaName) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Pilih Wilayah Terlebih Dahulu',
                    text: 'Silakan isi kelurahan atau kecamatan tujuan pada Langkah 1 terlebih dahulu untuk mengecek tarif ongkir.',
                    icon: 'info',
                    confirmButtonColor: '#00b207'
                });
            }
            return;
        }

        if (btn) btn.disabled = true;
        if (icon) icon.className = 'fa-solid fa-spinner fa-spin';
        if (text) text.textContent = 'Memuat...';

        let localCart = JSON.parse(localStorage.getItem('zyh_cart')) || [];
        const itemsPayload = localCart.map(item => ({
            name: item.name,
            value: item.price,
            weight: 1000,
            quantity: item.qty || 1
        }));

        const latEl = document.getElementById('latitude');
        const lngEl = document.getElementById('longitude');
        const destLat = latEl && latEl.value ? parseFloat(latEl.value) : null;
        const destLng = lngEl && lngEl.value ? parseFloat(lngEl.value) : null;

        fetch(window.checkoutConfig.biteshipRatesRoute || '/biteship/rates', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': window.checkoutConfig.csrfToken
            },
            body: JSON.stringify({
                destination_area_id: destinationAreaId,
                destination_area_name: destinationAreaName,
                latitude: (destLat !== null && !isNaN(destLat)) ? destLat : null,
                longitude: (destLng !== null && !isNaN(destLng)) ? destLng : null,
                items: itemsPayload
            })
        })
        .then(res => res.json())
        .then(data => {
            if (btn) btn.disabled = false;
            if (icon) icon.className = 'fa-solid fa-arrows-rotate';
            if (text) text.textContent = 'Cek Ongkir';

            if (data && data.success && data.couriers) {
                const couriers = data.couriers;
                const formatRupiah = (num) => 'Rp. ' + new Intl.NumberFormat('id-ID').format(num);

                const courierCards = [
                    { service: 'J&T', card: document.querySelector('.shipping-card-option[data-service="J&T"]'), costEl: document.getElementById('costJnt') },
                    { service: 'JNE', card: document.querySelector('.shipping-card-option[data-service="JNE"]'), costEl: document.getElementById('costJne') },
                    { service: 'SiCepat', card: document.querySelector('.shipping-card-option[data-service="SiCepat"]'), costEl: document.getElementById('costSicepat') },
                    { service: 'Maxim', card: document.querySelector('.shipping-card-option[data-service="Maxim"]'), costEl: document.getElementById('costMaxim') }
                ];

                courierCards.forEach(({ service, card, costEl }) => {
                    if (!card) return;
                    const radio = card.querySelector('input[type="radio"]');
                    if (couriers[service] !== undefined) {
                        card.classList.remove('disabled');
                        card.style.opacity = '';
                        card.style.pointerEvents = '';
                        card.setAttribute('data-cost', couriers[service]);
                        if (radio) radio.disabled = false;
                        if (costEl) costEl.textContent = formatRupiah(couriers[service]);
                    } else {
                        card.classList.add('disabled');
                        card.classList.remove('active');
                        card.style.opacity = '0.5';
                        card.style.pointerEvents = 'none';
                        card.setAttribute('data-cost', '');
                        if (radio) {
                            radio.disabled = true;
                            radio.checked = false;
                        }
                        if (costEl) costEl.textContent = 'Tidak tersedia';
                    }
                });

                // Recalculate currently active shipping option, or fallback to first available
                let activeCard = document.querySelector('.shipping-card-option.active:not(.disabled)');
                if (!activeCard) {
                    activeCard = document.querySelector('.shipping-card-option:not(.disabled)');
                    if (activeCard) {
                        window.selectShippingOption(activeCard);
                        return;
                    }
                }
                if (activeCard) {
                    const costAttr = activeCard.getAttribute('data-cost');
                    const cost = costAttr !== null && costAttr !== '' ? parseInt(costAttr, 10) : 0;
                    window.currentShippingCost = isNaN(cost) ? 0 : cost;
                    window.updateOrderTotalsWithShipping();
                }

                if (!silent && typeof Swal !== 'undefined') {
                    const Toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2500,
                        timerProgressBar: true
                    });
                    Toast.fire({
                        icon: 'success',
                        title: 'Tarif ongkir berhasil diperbarui'
                    });
                }
            }
        })
        .catch(err => {
            console.error('Failed to refresh shipping rates:', err);
            if (btn) btn.disabled = false;
            if (icon) icon.className = 'fa-solid fa-arrows-rotate';
            if (text) text.textContent = 'Cek Ongkir';
        });
    };
    window.toggleAddressLabel = function(chk) {
        const wrapper = document.getElementById('addressLabelWrapper');
        if (wrapper) {
            wrapper.style.display = chk.checked ? 'block' : 'none';
            if (chk.checked) {
                const inp = document.getElementById('newAddressLabel');
                if (inp && !inp.value) inp.value = 'Alamat Rumah';
            }
        }
    };
    window.toggleAddressAccordion = function(forceOpen) {
        const acc = document.getElementById('checkoutAddressAccordion');
        const body = document.getElementById('addressAccordionBody');
        const label = document.getElementById('accordionToggleLabel');
        const header = document.getElementById('addressAccordionHeader');
        if (!acc || !body) return;

        const isCurrentlyOpen = acc.classList.contains('open');
        const shouldOpen = (forceOpen !== undefined) ? forceOpen : !isCurrentlyOpen;

        if (shouldOpen) {
            acc.classList.add('open');
            body.style.maxHeight = '2500px';
            if (label) label.textContent = 'Tutup Detail';
            if (header) header.setAttribute('aria-expanded', 'true');

            // Invalidate Leaflet map layout after animation
            setTimeout(() => {
                if (typeof checkoutMap !== 'undefined' && checkoutMap) {
                    checkoutMap.invalidateSize();
                } else if (typeof window.checkoutMap !== 'undefined' && window.checkoutMap) {
                    window.checkoutMap.invalidateSize();
                }
            }, 350);
        } else {
            acc.classList.remove('open');
            body.style.maxHeight = '0px';
            if (label) label.textContent = 'Detail Alamat';
            if (header) header.setAttribute('aria-expanded', 'false');
        }
    };

    window.updateSummaryPreview = function(name, street, hasGps) {
        const sumName = document.getElementById('summaryRecipientName');
        const sumStreet = document.getElementById('summaryStreetAddress');
        const sumGps = document.getElementById('summaryGpsBadge');

        if (sumName && name) sumName.textContent = name;
        if (sumStreet && street) sumStreet.textContent = street;
        if (sumGps) {
            sumGps.style.display = hasGps ? 'inline-flex' : 'none';
        }
    };

    window.onSavedAddressDropdownChange = function(selectEl) {
        if (!selectEl) return;
        const val = selectEl.value;

        if (val === 'new') {
            window.selectNewAddress();
        } else {
            const opt = selectEl.options[selectEl.selectedIndex];
            if (opt && opt.dataset.address) {
                try {
                    const addr = JSON.parse(opt.dataset.address);
                    window.selectSavedAddress(addr);
                } catch (e) {
                    console.error("Gagal parse data alamat", e);
                }
            }
        }
    };

    window.selectSavedAddress = function(addr, cardEl) {
        if (!addr) return;
        document.querySelectorAll('.saved-address-card').forEach(c => c.classList.remove('active'));
        if (cardEl) cardEl.classList.add('active');

        const selectEl = document.getElementById('savedAddressSelect');
        if (selectEl && addr.id && selectEl.value !== String(addr.id)) {
            selectEl.value = String(addr.id);
        }

        const nameEl = document.getElementById('recipientName');
        const phoneEl = document.getElementById('recipientPhone');
        const areaInput = document.getElementById('areaSearchInput');
        const areaIdEl = document.getElementById('destinationAreaId');
        const postalEl = document.getElementById('postalCode');
        const streetEl = document.getElementById('streetAddress');
        const notesEl = document.getElementById('orderNotes');
        const latEl = document.getElementById('latitude');
        const lngEl = document.getElementById('longitude');
        const coordsDisplay = document.getElementById('coordsDisplay');
        const saveGroup = document.getElementById('saveAddressGroup');

        if (nameEl) nameEl.value = addr.recipient_name || '';
        if (phoneEl) phoneEl.value = addr.recipient_phone || '';
        if (areaInput) areaInput.value = addr.destination_area_name || '';
        if (areaIdEl) areaIdEl.value = addr.destination_area_id || '';
        if (postalEl) postalEl.value = addr.postal_code || '';
        if (streetEl) streetEl.value = addr.street_address || '';
        if (notesEl && addr.notes) notesEl.value = addr.notes;

        const hasGps = !!(addr.latitude && addr.longitude);
        if (hasGps) {
            if (latEl) latEl.value = addr.latitude;
            if (lngEl) lngEl.value = addr.longitude;
            if (coordsDisplay) coordsDisplay.textContent = `Titik koordinat tersimpan: ${parseFloat(addr.latitude).toFixed(5)}, ${parseFloat(addr.longitude).toFixed(5)}`;
            if (typeof checkoutMarker !== 'undefined' && checkoutMarker && typeof checkoutMap !== 'undefined' && checkoutMap) {
                const pos = [parseFloat(addr.latitude), parseFloat(addr.longitude)];
                checkoutMarker.setLatLng(pos);
                checkoutMap.setView(pos, 15);
            }
        } else {
            if (latEl) latEl.value = '';
            if (lngEl) lngEl.value = '';
            if (coordsDisplay) coordsDisplay.textContent = 'Klik peta atau seret penanda untuk menentukan lokasi Anda';
        }
        if (typeof window.clearCheckoutMapSearch === 'function') {
            window.clearCheckoutMapSearch();
        }

        window.updateSummaryPreview(addr.recipient_name, addr.street_address, hasGps);

        if (saveGroup) {
            saveGroup.style.display = 'none';
            const chk = document.getElementById('saveAddressCheckbox');
            if (chk) chk.checked = false;
            const labelWrap = document.getElementById('addressLabelWrapper');
            if (labelWrap) labelWrap.style.display = 'none';
        }
        if (typeof window.refreshShippingRates === 'function') {
            window.refreshShippingRates(true);
        }
    };

    window.selectNewAddress = function(cardEl) {
        document.querySelectorAll('.saved-address-card').forEach(c => c.classList.remove('active'));
        if (cardEl) cardEl.classList.add('active');

        const selectEl = document.getElementById('savedAddressSelect');
        if (selectEl && selectEl.value !== 'new') {
            selectEl.value = 'new';
        }
        if (typeof window.clearCheckoutMapSearch === 'function') {
            window.clearCheckoutMapSearch();
        }

        const nameEl = document.getElementById('recipientName');
        const phoneEl = document.getElementById('recipientPhone');
        const areaInput = document.getElementById('areaSearchInput');
        const areaIdEl = document.getElementById('destinationAreaId');
        const postalEl = document.getElementById('postalCode');
        const streetEl = document.getElementById('streetAddress');
        const saveGroup = document.getElementById('saveAddressGroup');

        if (nameEl) nameEl.value = (window.checkoutConfig && window.checkoutConfig.defaultUserName) || '';
        if (phoneEl) phoneEl.value = (window.checkoutConfig && window.checkoutConfig.defaultUserPhone) || '';
        if (areaInput) areaInput.value = '';
        if (areaIdEl) areaIdEl.value = '';
        if (postalEl) postalEl.value = '';
        if (streetEl) {
            streetEl.value = '';
        }
        const latEl = document.getElementById('latitude');
        const lngEl = document.getElementById('longitude');
        const coordsDisplay = document.getElementById('coordsDisplay');
        if (latEl) latEl.value = '';
        if (lngEl) lngEl.value = '';
        if (coordsDisplay) coordsDisplay.textContent = 'Klik peta atau seret penanda untuk menentukan lokasi Anda';

        window.updateSummaryPreview('Alamat Baru', 'Masukkan rincian alamat baru...', false);

        if (saveGroup) {
            saveGroup.style.display = 'block';
            const chk = document.getElementById('saveAddressCheckbox');
            if (chk) {
                chk.checked = true;
                window.toggleAddressLabel(chk);
            }
        }

        window.toggleAddressAccordion(true);
        if (streetEl) streetEl.focus();
    };
    document.addEventListener('DOMContentLoaded', function() {
        renderCustomTextCard();
        initAreaAutocomplete();
        document.querySelectorAll('input[name="paymentGroup"]').forEach(radio => {
            radio.addEventListener('change', () => window.updateOrderTotalsWithShipping());
        });
        window.updateOrderTotalsWithShipping();

        const acc = document.getElementById('checkoutAddressAccordion');
        const body = document.getElementById('addressAccordionBody');
        if (acc && body) {
            if (acc.classList.contains('open')) {
                body.style.maxHeight = '2500px';
            } else {
                body.style.maxHeight = '0px';
            }
        }
    });

    function initAreaAutocomplete() {
        const areaInput = document.getElementById('areaSearchInput');
        const areaIdInput = document.getElementById('destinationAreaId');
        const postalInput = document.getElementById('postalCode');
        const resultsContainer = document.getElementById('areaDropdownResults');
        if (!areaInput || !resultsContainer) return;

        let areaDebounceTimer = null;

        function escapeCheckoutHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function renderAreaResults(items, query) {
            if (!items || items.length === 0) {
                resultsContainer.innerHTML = `
                    <div class="area-dropdown-item" style="color: #64748b; cursor: default;">
                        Wilayah tidak ditemukan di daftar cepat. Anda dapat mengetik manual.
                    </div>
                `;
                resultsContainer.style.display = 'block';
                if (areaIdInput) areaIdInput.value = 'CUSTOM_' + query.replace(/[^a-zA-Z0-9]/g, '_').toUpperCase();
                return;
            }

            resultsContainer.innerHTML = items.map(area => `
                <div class="area-dropdown-item" data-area-id="${escapeCheckoutHtml(area.id)}" data-area-full="${escapeCheckoutHtml(area.name + ', ' + area.city)}" data-area-postal="${escapeCheckoutHtml(area.postal)}">
                    <strong>${escapeCheckoutHtml(area.name)}</strong>
                    <div class="area-detail">${escapeCheckoutHtml(area.city)} &bull; Kode Pos: ${escapeCheckoutHtml(area.postal)}</div>
                </div>
            `).join('');
            resultsContainer.style.display = 'block';

            resultsContainer.querySelectorAll('.area-dropdown-item[data-area-id]').forEach(el => {
                el.addEventListener('click', function() {
                    if (typeof window.selectArea === 'function') {
                        window.selectArea(this.dataset.areaId, this.dataset.areaFull, this.dataset.areaPostal);
                    }
                });
            });
        }

        areaInput.addEventListener('input', function() {
            const query = this.value.trim();
            if (query.length < 2) {
                resultsContainer.style.display = 'none';
                return;
            }

            clearTimeout(areaDebounceTimer);
            areaDebounceTimer = setTimeout(() => {
                fetch(`${(window.checkoutConfig && window.checkoutConfig.biteshipAreasRoute) || '/biteship/areas'}?search=${encodeURIComponent(query)}`)
                    .then(res => res.json())
                    .then(data => {
                        if (Array.isArray(data) && data.length > 0) {
                            renderAreaResults(data, query);
                        } else {
                            renderAreaResults([], query);
                        }
                    })
                    .catch(() => {
                        renderAreaResults([], query);
                    });
            }, 250);
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (!areaInput.contains(e.target) && !resultsContainer.contains(e.target)) {
                resultsContainer.style.display = 'none';
            }
        });
    }

    window.selectArea = function(id, name, postal) {
        const areaInput = document.getElementById('areaSearchInput');
        const areaIdInput = document.getElementById('destinationAreaId');
        const postalInput = document.getElementById('postalCode');
        const resultsContainer = document.getElementById('areaDropdownResults');

        if (areaInput) areaInput.value = name;
        if (areaIdInput) areaIdInput.value = id;
        if (postalInput) postalInput.value = postal;
        if (resultsContainer) resultsContainer.style.display = 'none';
        if (typeof window.refreshShippingRates === 'function') {
            window.refreshShippingRates(true);
        }
    };
    function renderCustomTextCard() {
        let localCart = JSON.parse(localStorage.getItem('zyh_cart')) || [];
        const card = document.getElementById('customCakeTextCard');
        const container = document.getElementById('customTextInputsContainer');
        if (!card || !container) return;

        const serverIds = (window.checkoutConfig && window.checkoutConfig.customTextProductIds) ? window.checkoutConfig.customTextProductIds : [];

        // Sync flags for items in localCart
        localCart.forEach(item => {
            if (serverIds.includes(String(item.id))) {
                item.bisa_custom_teks = true;
            }
        });

        const customItems = localCart.filter(item => 
            item.bisa_custom_teks === true || 
            item.bisa_custom_teks === 1 || 
            item.bisa_custom_teks === '1' || 
            item.bisa_custom_teks === 'true' ||
            serverIds.includes(String(item.id))
        );
        
        if (customItems.length === 0) {
            card.style.display = 'none';
            return;
        }

        const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        card.style.display = 'block';
        container.innerHTML = customItems.map(item => `
            <div class="form-group-custom" style="margin-bottom: 15px;">
                <label for="custom_text_${esc(item.id)}" style="font-weight: 600; color: #1a1a1a; font-size: 13.5px; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-cake-candles" style="color: #00b207;"></i> Tulisan di Atas Kue: <span style="color: #00b207;">${esc(item.name)}</span>
                </label>
                <input type="text" id="custom_text_${esc(item.id)}" class="form-input-custom custom-text-field"
                    placeholder="Contoh: Selamat Wisuda / Sukses Selalu / Terima Kasih"
                    value="${esc(item.custom_text || '')}"
                    onchange="saveCustomTextToCart('${esc(item.id)}', this.value)">
            </div>
        `).join('');
    }

    window.saveCustomTextToCart = function(id, text) {
        let localCart = JSON.parse(localStorage.getItem('zyh_cart')) || [];
        const item = localCart.find(i => i.id === id);
        if (item) {
            item.custom_text = text.trim();
            localStorage.setItem('zyh_cart', JSON.stringify(localCart));
        }
    };

    // Override window.submitOrder to integrate Midtrans Snap
    window.submitOrder = function() {
        const form = document.getElementById('checkoutForm');
        if (form && !form.checkValidity()) {
            window.toggleAddressAccordion(true);
            setTimeout(() => {
                form.reportValidity();
            }, 150);
            return;
        }

        let localCart = JSON.parse(localStorage.getItem('zyh_cart')) || [];
        if (localCart.length === 0) {
            Swal.fire({
                title: 'Kesalahan',
                text: 'Keranjang belanja kosong!',
                icon: 'error',
                confirmButtonColor: '#00b207'
            });
            return;
        }

        // Collect custom text values from inputs
        localCart.forEach(item => {
            const input = document.getElementById('custom_text_' + item.id);
            if (input) {
                item.custom_text = input.value.trim();
            }
        });
        localStorage.setItem('zyh_cart', JSON.stringify(localCart));

        const recipientNameEl = document.getElementById('recipientName');
        const recipientPhoneEl = document.getElementById('recipientPhone');
        const areaIdEl = document.getElementById('destinationAreaId');
        const postalEl = document.getElementById('postalCode');
        const addrEl = document.getElementById('streetAddress');
        const notesEl = document.getElementById('orderNotes');
        const latEl = document.getElementById('latitude');
        const lngEl = document.getElementById('longitude');

        let recipientName = recipientNameEl ? recipientNameEl.value.trim() : '';
        let recipientPhone = recipientPhoneEl ? recipientPhoneEl.value.trim() : '';
        let destinationAreaId = areaIdEl ? areaIdEl.value.trim() : '';
        let postalCode = postalEl ? postalEl.value.trim() : '';
        let streetAddress = addrEl ? addrEl.value : '';
        let notes = notesEl ? notesEl.value : '';
        let latitudeVal = latEl && latEl.value ? parseFloat(latEl.value) : null;
        let longitudeVal = lngEl && lngEl.value ? parseFloat(lngEl.value) : null;
        const payRadio = document.querySelector('input[name="paymentGroup"]:checked');
        const shipRadio = document.querySelector('input[name="shippingGroup"]:checked');
        let paymentVal = payRadio ? payRadio.value : 'COD';
        let shippingVal = shipRadio ? shipRadio.value : 'Maxim';
        let shippingCost = window.currentShippingCost !== undefined ? window.currentShippingCost : 20000;

        Swal.fire({
            title: 'Memproses Pesanan...',
            text: 'Harap tunggu sementara kami memverifikasi pesanan Anda.',
            allowOutsideClick: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        const routeUrl = window.checkoutConfig.checkoutPostRoute;
        const token = window.checkoutConfig.csrfToken;

        fetch(routeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token
            },
            body: JSON.stringify({
                items: localCart,
                address: streetAddress,
                notes: notes,
                payment_method: paymentVal,
                shipping_method: shippingVal,
                recipient_name: recipientName,
                recipient_phone: recipientPhone,
                destination_area_id: destinationAreaId,
                destination_area_name: document.getElementById('areaSearchInput')?.value || '',
                postal_code: postalCode,
                shipping_cost: shippingCost,
                save_address: document.getElementById('saveAddressCheckbox')?.checked || false,
                address_label: document.getElementById('newAddressLabel')?.value.trim() || '',
                latitude: latitudeVal,
                longitude: longitudeVal
            })
        })
        .then(response => response.json())
        .then(data => {
            Swal.close();
            if (data.success) {
                // Clear the cart locally immediately since order is created
                localStorage.removeItem('zyh_cart');
                if (typeof window.updateHeaderCart === 'function') {
                    window.cart = [];
                    window.updateHeaderCart();
                }

                // Redirect directly to the order success page (the customer can complete payment there)
                window.location.href = window.checkoutConfig.orderSuccessRoute + '?order_id=' + data.order.id;
            } else {
                Swal.fire({
                    title: 'Kesalahan!',
                    text: data.message || 'Terjadi kesalahan saat memproses pesanan.',
                    icon: 'error',
                    confirmButtonColor: '#00b207'
                });
            }
        })
        .catch(err => {
            Swal.close();
            Swal.fire({
                title: 'Error!',
                text: 'Koneksi ke server gagal. Harap coba lagi.',
                icon: 'error',
                confirmButtonColor: '#00b207'
            });
            console.error(err);
        });
    };

    document.addEventListener('DOMContentLoaded', function() {
        const destinationAreaId = document.getElementById('destinationAreaId')?.value;
        const destinationAreaName = document.getElementById('areaSearchInput')?.value;
        if (destinationAreaId || destinationAreaName) {
            if (typeof window.refreshShippingRates === 'function') {
                window.refreshShippingRates(true);
            }
        }
    });
