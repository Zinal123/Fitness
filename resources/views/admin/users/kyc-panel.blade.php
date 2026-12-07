{{-- Sign-up approval of a member: who decided, why, and approve / reject. Needs $user. --}}
<div class="rounded-lg bg-white p-6 shadow-sm" id="kyc">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold text-gray-800">Sign-up approval</h2>
        <x-kyc-status :status="$user->kyc_status" />
    </div>

    @if ($errors->any())
        <p class="mt-3 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</p>
    @endif

    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-gray-500">Signed up</dt><dd class="font-medium text-gray-900">{{ ($user->kyc_submitted_at ?? $user->created_at)->format('d M Y H:i') }}</dd></div>
        @if ($user->kyc_reviewed_at)
            <div>
                <dt class="text-gray-500">Reviewed</dt>
                <dd class="font-medium text-gray-900">{{ $user->kyc_reviewed_at->format('d M Y H:i') }}@if ($user->kycReviewer) by {{ $user->kycReviewer->name }}@endif</dd>
            </div>
        @endif
        @if ($user->kyc_status === 'rejected')
            <div class="sm:col-span-2"><dt class="text-gray-500">Reason given</dt><dd class="whitespace-pre-line font-medium text-gray-900">{{ $user->kyc_rejection_reason }}</dd></div>
        @endif
    </dl>

    @php($detail = $user->kycDetail)
    <div class="mt-4 border-t border-gray-100 pt-4">
        <h3 class="text-sm font-semibold text-gray-800">Sign-up details</h3>
        @if (! $detail)
            <p class="mt-2 text-sm text-amber-800">The member has not filled in their sign-up details yet.</p>
        @else
            @if ($detail->missing())
                <p class="mt-2 text-sm text-amber-800">Still missing: {{ implode(', ', $detail->missing()) }}.</p>
            @endif
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">ID type</dt><dd class="font-medium text-gray-900">{{ $detail->id_type_label ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Married status</dt><dd class="font-medium text-gray-900">{{ $detail->marital_label ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">Emergency contact</dt><dd class="font-medium text-gray-900">{{ $detail->emergency_contact_name ?: '—' }}@if ($detail->emergency_contact_phone) · {{ $detail->emergency_contact_phone }}@endif</dd></div>
                <div><dt class="text-gray-500">Biometric check-in consent</dt><dd class="font-medium text-gray-900">@if ($detail->biometric_consent) Given {{ $detail->biometric_consented_at?->format('d M Y') }} @else Not given @endif</dd></div>
            </dl>
            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                @can('viewKyc', $user)
                    @foreach (['id' => 'ID proof', 'photo' => 'Photo', 'signature' => 'Signature'] as $kind => $label)
                        @if ($detail->{\App\Models\KycDetail::FILES[$kind]})
                            <a href="{{ route('admin.users.kyc.file', [$user, $kind]) }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">Open {{ strtolower($label) }}</a>
                        @endif
                    @endforeach
                @endcan
            </div>
        @endif
    </div>

    @can('review', $user)
        @if ($user->kyc_status !== 'approved')
            <div class="mt-4 flex flex-wrap items-start gap-6 border-t border-gray-100 pt-4">
                <form method="POST" action="{{ route('admin.users.kyc.approve', $user) }}">
                    @csrf
                    <button class="rounded-md bg-green-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-500">Approve</button>
                </form>

                @if ($user->kyc_status === 'pending')
                    <form method="POST" action="{{ route('admin.users.kyc.reject', $user) }}" class="w-full max-w-sm space-y-2">
                        @csrf
                        <label class="text-sm text-gray-700" for="kyc-reason">Reject, and tell them why</label>
                        <textarea id="kyc-reason" name="reason" rows="3" required minlength="5" maxlength="500" placeholder="Reason (the member sees this)"
                                  class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500">{{ old('reason') }}</textarea>
                        <button class="rounded-md bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Reject</button>
                    </form>
                @endif
            </div>
        @endif
    @endcan
</div>
