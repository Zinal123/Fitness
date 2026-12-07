{{-- The sign-up details a member gives for staff to check. Expects: $detail (KycDetail or null). --}}
@php
    $detail ??= new \App\Models\KycDetail;
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $file = 'mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-indigo-700 hover:file:bg-indigo-100';
@endphp

<section class="rounded-lg bg-white p-6 shadow-sm">
    <h2 class="text-lg font-semibold text-gray-900">Your sign-up details</h2>
    <p class="mt-1 text-sm text-gray-600">Only the gym staff who approve sign-ups can see these. Files are kept private.</p>

    <form method="POST" action="{{ route('kyc.details') }}" enctype="multipart/form-data" class="mt-5 space-y-5" id="kyc-details">
        @csrf

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="id_type" value="ID proof type" />
                <select id="id_type" name="id_type" required class="{{ $input }}">
                    <option value="">Choose…</option>
                    @foreach (\App\Models\KycDetail::ID_TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(old('id_type', $detail->id_type) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('id_type')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="id_proof" value="ID proof (photo or PDF)" />
                <input id="id_proof" type="file" name="id_proof" accept="image/png,image/jpeg,image/webp,application/pdf" class="{{ $file }}">
                @if ($detail->id_proof_path)
                    <p class="mt-1 text-xs text-green-700">Saved. Choose a file only to replace it.</p>
                @endif
                <x-input-error :messages="$errors->get('id_proof')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="photo" value="Your photo (a clear picture of your face)" />
            {{-- On a phone "capture" opens the front camera so the photo is taken live. --}}
            <input id="photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp" capture="user" class="{{ $file }}">
            @if ($detail->photo_path)
                <p class="mt-1 text-xs text-green-700">Saved. Take a new one only to replace it.</p>
            @endif
            <x-input-error :messages="$errors->get('photo')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="signature-pad" value="Your signature" />
            <canvas id="signature-pad" width="500" height="160" class="mt-1 w-full touch-none rounded-md border border-gray-300 bg-white" aria-label="Sign here with your finger or mouse"></canvas>
            <input type="hidden" name="signature" id="signature" value="">
            <div class="mt-1 flex items-center gap-4 text-xs text-gray-500">
                <button type="button" id="signature-clear" class="text-indigo-600 hover:underline">Clear</button>
                @if ($detail->signature_path)
                    <span class="text-green-700">Saved. Sign again only to replace it.</span>
                @endif
            </div>
            <x-input-error :messages="$errors->get('signature')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="emergency_contact_name" value="Emergency contact name" />
                <input id="emergency_contact_name" name="emergency_contact_name" type="text" maxlength="100" required value="{{ old('emergency_contact_name', $detail->emergency_contact_name) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('emergency_contact_name')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="emergency_contact_phone" value="Emergency contact number" />
                <input id="emergency_contact_phone" name="emergency_contact_phone" type="tel" required value="{{ old('emergency_contact_phone', $detail->emergency_contact_phone) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('emergency_contact_phone')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="marital_status" value="Married status" />
            <select id="marital_status" name="marital_status" required class="{{ $input }} sm:max-w-xs">
                <option value="">Choose…</option>
                @foreach (\App\Models\KycDetail::MARITAL as $value => $label)
                    <option value="{{ $value }}" @selected(old('marital_status', $detail->marital_status) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('marital_status')" class="mt-2" />
        </div>

        <div>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="biometric_consent" value="1" @checked(old('biometric_consent', $detail->biometric_consent)) class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <span>I agree that the gym may use my fingerprint or face (biometric check-in) to record my visits.</span>
            </label>
            <x-input-error :messages="$errors->get('biometric_consent')" class="mt-2" />
        </div>

        <x-primary-button>Save my details</x-primary-button>
    </form>
</section>

<script>
    (function () {
        const canvas = document.getElementById('signature-pad');
        const field = document.getElementById('signature');
        const context = canvas.getContext('2d');
        let drawing = false;
        let signed = false;

        context.lineWidth = 2;
        context.lineCap = 'round';
        context.strokeStyle = '#111827';

        function point(event) {
            const box = canvas.getBoundingClientRect();
            return [(event.clientX - box.left) * (canvas.width / box.width), (event.clientY - box.top) * (canvas.height / box.height)];
        }

        canvas.addEventListener('pointerdown', function (event) {
            drawing = true;
            const [x, y] = point(event);
            context.beginPath();
            context.moveTo(x, y);
            canvas.setPointerCapture(event.pointerId);
        });

        canvas.addEventListener('pointermove', function (event) {
            if (!drawing) return;
            const [x, y] = point(event);
            context.lineTo(x, y);
            context.stroke();
            signed = true;
        });

        function stop() { drawing = false; }
        canvas.addEventListener('pointerup', stop);
        canvas.addEventListener('pointercancel', stop);

        document.getElementById('signature-clear').addEventListener('click', function () {
            context.clearRect(0, 0, canvas.width, canvas.height);
            signed = false;
            field.value = '';
        });

        // Only send a signature when one was drawn; otherwise the saved one stays.
        document.getElementById('kyc-details').addEventListener('submit', function () {
            field.value = signed ? canvas.toDataURL('image/png') : '';
        });
    })();
</script>
