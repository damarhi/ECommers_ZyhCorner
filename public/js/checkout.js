window.currentShippingCost = 0;
window.deliveryEstimateInfo = null;

    function calculateHaversineKm(lat1, lng1, lat2, lng2) {
        const toRad = (deg) => (deg * Math.PI) / 180;
        const R = 6371;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
                  Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
    }

    function estimateDeliveryFeeByDistance(km) {
        if (km <= 2) return 8000;
        const raw = 8000 + ((km - 2) * 2500);
        return Math.ceil(raw / 1000) * 1000;
    }

    window.selectShippingOption = function(cardEl) {
        if (!cardEl || cardEl.classList.contains('disabled')) return;
        document.querySelectorAll('.shipping-card-option').forEach(el => el.classList.remove('active'));
        cardEl.classList.add('active');
        const radio = cardEl.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;

        const isDelivery = (cardEl.getAttribute('data-service') || '').toLowerCase() === 'delivery';
        const noticeEl = document.getElementById('deliveryNoticeBanner');
        if (noticeEl) {
            noticeEl.style.display = isDelivery ? 'block' : 'none';
        }

        window.currentShippingCost = 0;
        if (isDelivery && typeof window.refreshShippingRates === 'function') {
            window.refreshShippingRates(true);
        }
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
        
        const selectedShipping = document.querySelector('input[name="shippingGroup"]:checked')?.value || 'Pick Up';
        const isDeliverySelected = selectedShipping.toLowerCase() === 'delivery';
        const noticeEl = document.getElementById('deliveryNoticeBanner');
        if (noticeEl) {
            noticeEl.style.setProperty('display', isDeliverySelected ? 'block' : 'none', 'important');
        }
        const cost = 0;
        if (shippingEl) {
            if (isDeliverySelected) {
                shippingEl.className = 'value';
                shippingEl.style.color = '#b45309';
                shippingEl.style.fontWeight = '600';
                shippingEl.textContent = 'Bayar ke kurir';
            } else {
                shippingEl.className = 'value free-badge';
                shippingEl.style.color = '';
                shippingEl.style.fontWeight = '';
                shippingEl.textContent = 'Gratis';
            }
        }

        const deliveryEstRowEl = document.getElementById('summaryDeliveryEstRow');
        const deliveryEstLabelEl = document.getElementById('summaryDeliveryEstLabel');
        const deliveryEstEl = document.getElementById('summaryDeliveryEst');
        if (deliveryEstRowEl && deliveryEstLabelEl && deliveryEstEl) {
            if (isDeliverySelected) {
                deliveryEstRowEl.style.display = 'flex';
                if (window.deliveryEstimateInfo) {
                    const kmText = window.deliveryEstimateInfo.km.toFixed(1).replace('.', ',');
                    deliveryEstLabelEl.textContent = `Perkiraan Ongkir Kurir (~${kmText} km)`;
                    deliveryEstEl.textContent = '~Rp. ' + new Intl.NumberFormat('id-ID').format(window.deliveryEstimateInfo.fee);
                } else {
                    deliveryEstLabelEl.textContent = 'Perkiraan Ongkir Kurir';
                    deliveryEstEl.textContent = 'Pilih titik peta';
                }
            } else {
                deliveryEstRowEl.style.display = 'none';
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
        const latEl = document.getElementById('latitude');
        const lngEl = document.getElementById('longitude');
        const destLat = latEl && latEl.value ? parseFloat(latEl.value) : null;
        const destLng = lngEl && lngEl.value ? parseFloat(lngEl.value) : null;
        const costDeliveryEl = document.getElementById('costDelivery');

        if (destLat === null || isNaN(destLat) || destLng === null || isNaN(destLng)) {
            window.deliveryEstimateInfo = null;
            if (costDeliveryEl) {
                costDeliveryEl.textContent = 'Pilih titik peta';
            }
            window.updateOrderTotalsWithShipping();
            if (!silent && typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Pilih Titik Lokasi di Peta',
                    text: 'Silakan tentukan titik lokasi pengiriman pada peta di Langkah 1 untuk menghitung perkiraan jarak dan ongkos kirim Delivery.',
                    icon: 'info',
                    confirmButtonColor: '#00b207'
                });
            }
            return;
        }

        const storeLat = Number(window.checkoutConfig?.storeLat ?? 0.40384);
        const storeLng = Number(window.checkoutConfig?.storeLng ?? 101.85588);

        if (costDeliveryEl) {
            costDeliveryEl.textContent = 'Menghitung...';
        }

        const applyDistanceResult = (km) => {
            const fee = estimateDeliveryFeeByDistance(km);
            window.deliveryEstimateInfo = { km, fee };
            window.currentShippingCost = 0;

            if (costDeliveryEl) {
                const kmText = km.toFixed(1).replace('.', ',');
                costDeliveryEl.textContent = `${kmText} km`;
            }

            window.updateOrderTotalsWithShipping();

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
                    title: 'Perkiraan jarak rute & ongkir Delivery diperbarui'
                });
            }
        };

        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 4000);
        const osrmUrl = `https://router.project-osrm.org/route/v1/driving/${storeLng},${storeLat};${destLng},${destLat}?overview=false`;

        fetch(osrmUrl, { signal: controller.signal })
            .then(res => res.json())
            .then(data => {
                clearTimeout(timeoutId);
                const meters = data?.routes?.[0]?.distance;
                if (typeof meters === 'number' && meters >= 0) {
                    applyDistanceResult(meters / 1000);
                } else {
                    applyDistanceResult(calculateHaversineKm(storeLat, storeLng, destLat, destLng));
                }
            })
            .catch(() => {
                clearTimeout(timeoutId);
                applyDistanceResult(calculateHaversineKm(storeLat, storeLng, destLat, destLng));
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
        const latEl = document.getElementById('latitude');
        const lngEl = document.getElementById('longitude');
        if (latEl) latEl.addEventListener('change', () => window.refreshShippingRates(true));
        if (lngEl) lngEl.addEventListener('change', () => window.refreshShippingRates(true));

        document.querySelectorAll('input[name="shippingGroup"]').forEach(radio => {
            radio.addEventListener('change', function() {
                const card = this.closest('.shipping-card-option');
                if (card) window.selectShippingOption(card);
            });
        });

        const checkedShipping = document.querySelector('input[name="shippingGroup"]:checked');
        if (checkedShipping) {
            const card = checkedShipping.closest('.shipping-card-option');
            if (card) window.selectShippingOption(card);
        }

        if ((latEl && latEl.value) && (lngEl && lngEl.value)) {
            if (typeof window.refreshShippingRates === 'function') {
                window.refreshShippingRates(true);
            }
        }
    });
