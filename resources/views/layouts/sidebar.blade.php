@php
    $link = fn (bool $active) => 'class="'.'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition '
        .($active ? 'bg-indigo-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white').'"'.($active ? ' aria-current="page"' : '');
    $user = auth()->user();
    // A member whose membership ended only gets the renew screen, so the other member links are hidden.
    $locked = request()->attributes->get('must_renew') ?? $user->mustRenewMembership();
    // A member whose sign-up is waiting for approval (or rejected) only gets the approval page and their account links.
    $kycWait = request()->attributes->get('kyc_wait') ?? $user->mustWaitForKyc();
@endphp

<aside
    id="sidebar"
    :class="sidebar ? 'translate-x-0' : '-translate-x-full invisible lg:visible'"
    class="fixed inset-y-0 start-0 z-40 w-64 shrink-0 -translate-x-full bg-gray-900 transition-all lg:static lg:translate-x-0 lg:min-h-screen"
>
    <div class="flex h-16 items-center justify-between px-5 border-b border-gray-800">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2 text-white font-bold text-lg">
            <svg class="h-7 w-7 text-indigo-400" viewBox="0 0 24 24" fill="currentColor"><path d="M20.57 14.86 22 13.43 20.57 12 17 15.57 8.43 7 12 3.43 10.57 2 9.14 3.43 7.71 2 5.57 4.14 4.14 2.71 2.71 4.14l1.43 1.43L2 7.71l1.43 1.43L2 10.57 3.43 12 7 8.43 15.57 17 12 20.57 13.43 22l1.43-1.43L16.29 22l2.14-2.14 1.43 1.43 1.43-1.43-1.43-1.43L22 16.29z"/></svg>
            {{ config('app.name') }}
        </a>
        <button id="sidebar-close" @click="sidebar = false" class="lg:hidden text-gray-400 hover:text-white" aria-label="Close menu">&times;</button>
    </div>

    <nav class="px-3 py-4 space-y-1" aria-label="Main menu">
        <a href="{{ route('dashboard') }}" {!! $link(request()->routeIs('dashboard')) !!}>
            <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Dashboard
        </a>

        @if ($kycWait)
            <a href="{{ route('kyc.status') }}" {!! $link(request()->routeIs('kyc.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Approval status
            </a>
        @endif

        @unless ($kycWait)
        @canany(['users.view', 'roles.view', 'permissions.view', 'audit.view', 'broadcasts.view', 'rules.view', 'penalties.view', 'feedback.view', 'location.view', 'controls.view'])
            <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Administration</p>
        @endcanany

        @can('users.view')
            <a href="{{ route('admin.users.index') }}" {!! $link(request()->routeIs('admin.users.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Users
            </a>
        @endcan

        @can('controls.view')
            <a href="{{ route('admin.controls.show') }}" {!! $link(request()->routeIs('admin.controls.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                Global controls
            </a>
        @endcan

        @can('location.view')
            <a href="{{ route('admin.location.edit') }}" {!! $link(request()->routeIs('admin.location.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Location and access
            </a>
        @endcan

        @can('rules.view')
            <a href="{{ route('admin.rules.index') }}" {!! $link(request()->routeIs('admin.rules.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Gym rules
            </a>
        @endcan

        @can('penalties.view')
            <a href="{{ route('admin.penalties.index') }}" {!! $link(request()->routeIs('admin.penalties.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                Penalties
            </a>
        @endcan

        @can('feedback.view')
            <a href="{{ route('admin.feedback.index') }}" {!! $link(request()->routeIs('admin.feedback.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                Feedback
                @php($waitingFeedback = \App\Models\FeedbackTicket::awaitingStaff()->count())
                @if ($waitingFeedback > 0)
                    <span class="ms-auto rounded-full bg-amber-500/20 px-2 text-[10px] font-semibold text-amber-300">{{ $waitingFeedback }}</span>
                @endif
            </a>
        @endcan

        @can('broadcasts.view')
            <a href="{{ route('admin.broadcasts.index') }}" {!! $link(request()->routeIs('admin.broadcasts.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                Announcements
            </a>
        @endcan

        @can('kyc.view')
            <a href="{{ route('admin.kyc.index') }}" {!! $link(request()->routeIs('admin.kyc.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Sign-up approvals
                @php($waiting = \App\Models\User::where('kyc_status', 'pending')->count())
                @if ($waiting > 0)
                    <span class="ms-auto rounded-full bg-amber-500/20 px-2 text-[10px] font-semibold text-amber-300">{{ $waiting }}</span>
                @endif
            </a>
        @endcan

        @can('roles.view')
            <a href="{{ route('admin.roles.index') }}" {!! $link(request()->routeIs('admin.roles.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Roles
            </a>
        @endcan

        @can('permissions.view')
            <a href="{{ route('admin.permissions.index') }}" {!! $link(request()->routeIs('admin.permissions.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                Permissions
            </a>
        @endcan

        @can('audit.view')
            <a href="{{ route('admin.audit.index') }}" {!! $link(request()->routeIs('admin.audit.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Audit log
            </a>
        @endcan

        @canany(['exercises.view', 'schedules.view', 'videos.view', 'teaching.view', 'body_chart.view'])
            <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Training</p>
        @endcanany

        @can('schedules.view')
            <a href="{{ route('admin.schedules.index') }}" {!! $link(request()->routeIs('admin.schedules.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Client schedules
            </a>
        @endcan

        @can('exercises.view')
            <a href="{{ route('admin.exercises.index') }}" {!! $link(request()->routeIs('admin.exercises.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                Exercise library
            </a>
        @endcan

        @can('body_chart.view')
            <a href="{{ route('admin.body-chart.index') }}" {!! $link(request()->routeIs('admin.body-chart.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/></svg>
                Body chart
            </a>
        @endcan

        @can('teaching.view')
            <a href="{{ route('admin.teaching.index') }}" {!! $link(request()->routeIs('admin.teaching.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                My classes
            </a>
        @endcan

        @can('videos.view')
            <a href="{{ route('admin.videos.index') }}" {!! $link(request()->routeIs('admin.videos.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                Video library
            </a>
        @endcan

        @can('my_videos.view')
            @unless ($locked)
            <a href="{{ route('my-videos') }}" {!! $link(request()->routeIs('my-videos*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                Training videos
            </a>
            @endunless
        @endcan

        @can('my_body_chart.view')
            @unless ($locked)
            <a href="{{ route('my-body-chart') }}" {!! $link(request()->routeIs('my-body-chart')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7a2 2 0 100-4 2 2 0 000 4zm-7 3h14M12 10v5m0 0l-3 6m3-6l3 6"/></svg>
                Exercises by muscle
            </a>
            @endunless
        @endcan

        @can('my_schedule.view')
            @unless ($locked)
            <a href="{{ route('my-schedule') }}" {!! $link(request()->routeIs('my-schedule')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                My schedule
            </a>
            @endunless
        @endcan

        @can('attendance.view')
            <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Front desk</p>
            <a href="{{ route('admin.attendance.index') }}" {!! $link(request()->routeIs('admin.attendance.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Attendance
            </a>
        @endcan

        @can('reports.view')
            <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Insights</p>
            <a href="{{ route('admin.reports.index') }}" {!! $link(request()->routeIs('admin.reports.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                Reports
            </a>
        @endcan

        {{-- Customers' own links (book a class, my membership, ...) carry no heading, like the rest of their menu. --}}
        @can('classes.view')
            <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Classes</p>
        @endcan

        @can('classes.view')
            <a href="{{ route('admin.sessions.index') }}" {!! $link(request()->routeIs('admin.sessions.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Class timetable
            </a>
            <a href="{{ route('admin.classes.index') }}" {!! $link(request()->routeIs('admin.classes.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                Classes
            </a>
        @endcan

        @can('my_bookings.view')
            @unless ($locked)
            <a href="{{ route('my-classes') }}" {!! $link(request()->routeIs('my-classes*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Book a class
            </a>
            @endunless
        @endcan

        @canany(['plans.view', 'promo_codes.view', 'memberships.view', 'payments.view', 'membership_requests.view'])
            <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Memberships</p>
        @endcanany

        @can('memberships.view')
            <a href="{{ route('admin.memberships.index') }}" {!! $link(request()->routeIs('admin.memberships.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                Memberships
            </a>
        @endcan

        @can('membership_requests.view')
            <a href="{{ route('admin.membership-requests.index') }}" {!! $link(request()->routeIs('admin.membership-requests.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                Requests
                @php($waitingRequests = \App\Models\MembershipRequest::pending()->count())
                @if ($waitingRequests > 0)
                    <span class="ms-auto rounded-full bg-amber-500/20 px-2 text-[10px] font-semibold text-amber-300">{{ $waitingRequests }}</span>
                @endif
            </a>
        @endcan

        @can('data_requests.view')
            <a href="{{ route('admin.data-requests.index') }}" {!! $link(request()->routeIs('admin.data-requests.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Deletion requests
                @php($waitingDeletions = \App\Models\DataRequest::waiting()->count())
                @if ($waitingDeletions > 0)
                    <span class="ms-auto rounded-full bg-amber-500/20 px-2 text-[10px] font-semibold text-amber-300">{{ $waitingDeletions }}</span>
                @endif
            </a>
        @endcan

        @can('payments.view')
            <a href="{{ route('admin.payments.index') }}" {!! $link(request()->routeIs('admin.payments.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
                Payments
            </a>
        @endcan

        @can('plans.view')
            <a href="{{ route('admin.plans.index') }}" {!! $link(request()->routeIs('admin.plans.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                Membership plans
            </a>
        @endcan

        @can('promo_codes.view')
            <a href="{{ route('admin.promo-codes.index') }}" {!! $link(request()->routeIs('admin.promo-codes.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                Promo codes
            </a>
        @endcan

        @can('my_membership.view')
            <a href="{{ route('my-membership') }}" {!! $link(request()->routeIs('my-membership', 'my-membership.*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                My membership
            </a>
        @endcan

        @can('my_messages.view')
            @if ($user->hasRole('customer'))
                <a href="{{ route('my-messages') }}" {!! $link(request()->routeIs('my-messages')) !!}>
                    <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    My messages
                    @php($unread = \App\Models\ClientMessage::where('customer_id', $user->id)->whereNull('read_at')->count())
                    @if ($unread > 0)
                        <span class="ms-auto rounded-full bg-indigo-500/30 px-2 text-[10px] font-semibold text-indigo-200">{{ $unread }}</span>
                    @endif
                </a>
            @endif
        @endcan

        @can('my_feedback.view')
            @if ($user->hasRole('customer'))
                <a href="{{ route('my-feedback.index') }}" {!! $link(request()->routeIs('my-feedback.*')) !!}>
                    <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                    Feedback
                </a>
            @endif
        @endcan

        @can('my_rules.view')
            @if ($user->hasRole('customer'))
                <a href="{{ route('my-rules') }}" {!! $link(request()->routeIs('my-rules*')) !!}>
                    <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Gym rules
                    @php($toAcknowledge = \App\Models\Penalty::where('customer_id', $user->id)->where('status', 'issued')->count())
                    @if ($toAcknowledge > 0)
                        <span class="ms-auto rounded-full bg-amber-500/20 px-2 text-[10px] font-semibold text-amber-300">{{ $toAcknowledge }}</span>
                    @endif
                </a>
            @endif
        @endcan

        @can('my_payments.view')
            <a href="{{ route('my-payments') }}" {!! $link(request()->routeIs('my-payments*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
                My payments
            </a>
        @endcan

        @can('my_diet.view')
            @unless ($locked)
            <a href="{{ route('my-diet') }}" {!! $link(request()->routeIs('my-diet*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                My diet
            </a>
            @endunless
        @endcan

        @can('my_attendance.view')
            @unless ($locked)
            <a href="{{ route('my-attendance') }}" {!! $link(request()->routeIs('my-attendance')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                My attendance
            </a>
            @endunless
        @endcan

        @can('my_progress.view')
            @unless ($locked)
            <a href="{{ route('my-progress') }}" {!! $link(request()->routeIs('my-progress*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 17l6-6 4 4 8-8M14 7h7v7"/></svg>
                My progress
            </a>
            @endunless
        @endcan

        @can('my_fitness.view')
            @unless ($locked)
            <a href="{{ route('my-fitness') }}" {!! $link(request()->routeIs('my-fitness*')) !!}>
                <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                My fitness profile
            </a>
            @endunless
        @endcan

        @endunless

        <p class="px-3 pt-5 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Account</p>
        <a href="{{ route('two-factor.show') }}" {!! $link(request()->routeIs('two-factor.*')) !!}>
            <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/></svg>
            Two-step login
            @if (auth()->user()->hasTwoFactorEnabled())
                <span class="ms-auto rounded-full bg-green-500/20 px-2 text-[10px] font-semibold text-green-400">ON</span>
            @endif
        </a>
        @can('my_notices.view')
            @if ($user->hasRole('customer'))
                <a href="{{ route('my-notices') }}" {!! $link(request()->routeIs('my-notices')) !!}>
                    <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    Notifications
                    @php($unreadNotices = \App\Models\MemberNotice::where('user_id', $user->id)->unread()->count())
                    @if ($unreadNotices > 0)
                        <span class="ms-auto rounded-full bg-indigo-500/30 px-2 text-[10px] font-semibold text-indigo-200">{{ $unreadNotices }}</span>
                    @endif
                </a>
            @endif
        @endcan

        @can('my_data.view')
            @if ($user->hasRole('customer'))
                <a href="{{ route('my-data') }}" {!! $link(request()->routeIs('my-data*')) !!}>
                    <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Privacy and my data
                </a>
            @endif
        @endcan
        <a href="{{ route('profile.edit') }}" {!! $link(request()->routeIs('profile.*')) !!}>
            <svg aria-hidden="true" focusable="false" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            My profile
        </a>
    </nav>

    <div class="absolute bottom-0 inset-x-0 border-t border-gray-800 p-4">
        <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
        <p class="text-xs text-gray-400">{{ $user->roles->pluck('name')->map(fn ($r) => ucwords(str_replace('-', ' ', $r)))->join(', ') ?: 'No role' }}</p>
    </div>
</aside>
