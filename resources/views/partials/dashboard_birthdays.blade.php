{{-- Birthdays cards (same on admin, receptionist, teacher, accountant, librarian dashboards). Needs $dashboardBirthdays (DashboardBirthdaysService); wrap in @can('access-dashboard-birthdays'). Renders its own row: Student Birthdays card (only with the student list) + Staff Birthdays card, each a carousel. Day + month only, never year or age --}}
@php
	$bdToday = $dashboardBirthdays['mode'] === 'today';
	$bdCards = [];
	if ($dashboardBirthdays['show_students']) {
		$bdCards['students'] = ['title' => 'Student Birthdays', 'items' => $dashboardBirthdays['students']];
	}
	$bdCards['staff'] = ['title' => 'Staff Birthdays', 'items' => $dashboardBirthdays['staff']];
@endphp
<div class="row">
	@foreach($bdCards as $bdKey => $bdCard)
	@php
		$bdCount = count($bdCard['items']);
		$bdCarouselId = 'dashboardBirthdaysCarousel-' . $bdKey;
	@endphp
	<div class="col-12 col-xl-6 d-flex">
		<div class="card radius-10 w-100" id="dashboardBirthdaysCard-{{ $bdKey }}">
			<div class="card-header">
				<div class="d-flex align-items-center">
					<i class="bx bx-cake fs-4 text-primary me-2"></i>
					<div>
						<h6 class="mb-0">{{ $bdCard['title'] }}</h6>
						<div class="font-13 text-secondary">{{ $bdToday ? 'Today' : 'Next 7 days' }}</div>
					</div>
					<span class="badge bg-primary rounded-pill ms-auto">{{ $bdCount }}</span>
				</div>
			</div>
			<div class="card-body">
				@if($bdCount === 0)
					<div class="dashboard-birthdays-empty d-flex flex-column align-items-center justify-content-center text-center text-secondary">
						<i class="bx bx-cake dashboard-birthdays-empty-icon"></i>
						<div class="mt-2">{{ $bdToday ? 'No birthdays today' : 'No birthdays in the next 7 days' }}</div>
					</div>
				@else
					<div id="{{ $bdCarouselId }}" class="carousel slide dashboard-birthdays-carousel" @if($bdCount > 1) data-bs-ride="carousel" data-bs-interval="4000" data-bs-pause="hover" data-bs-wrap="true" @endif>
						<div class="carousel-inner">
							@foreach($bdCard['items'] as $bdItem)
							<div class="carousel-item {{ $loop->first ? 'active' : '' }}">
								<div class="dashboard-birthdays-slide d-flex align-items-center justify-content-center px-5 pt-2 pb-5">
									<div class="dashboard-birthdays-person dashboard-birthdays-tone-{{ $bdItem['tone'] }} d-flex flex-column text-center rounded-4 shadow-sm overflow-hidden">
										<div class="dashboard-birthdays-band py-2 px-2 fw-semibold"><i class="bx bx-cake me-1"></i>{{ $bdItem['is_today'] ? 'Happy Birthday!' : 'Upcoming Birthday' }}</div>
										<div class="flex-grow-1 d-flex flex-column align-items-center justify-content-evenly px-3 py-3">
											@if($bdItem['photo_url'])
												<img src="{{ $bdItem['photo_url'] }}" alt="" class="dashboard-birthdays-avatar">
											@else
												<span class="dashboard-birthdays-avatar dashboard-birthdays-avatar-initials d-flex align-items-center justify-content-center fw-semibold">{{ $bdItem['initials'] }}</span>
											@endif
											<div>
												<div class="fw-bold fs-5 text-break">{{ $bdItem['name'] }}</div>
												<div class="font-13 text-secondary text-break">{{ $bdItem['meta'] ?: '-' }}</div>
											</div>
										</div>
										<div class="px-3 pb-3">
											@if($bdItem['is_today'])
												<span class="badge bg-success">Today</span>
											@else
												<span class="badge bg-secondary">{{ $bdItem['day_month'] }} &middot; {{ $bdItem['badge'] }}</span>
											@endif
										</div>
									</div>
								</div>
							</div>
							@endforeach
						</div>
						@if($bdCount > 1)
						<button class="carousel-control-prev" type="button" data-bs-target="#{{ $bdCarouselId }}" data-bs-slide="prev">
							<span class="carousel-control-prev-icon" aria-hidden="true"></span>
							<span class="visually-hidden">Previous</span>
						</button>
						<button class="carousel-control-next" type="button" data-bs-target="#{{ $bdCarouselId }}" data-bs-slide="next">
							<span class="carousel-control-next-icon" aria-hidden="true"></span>
							<span class="visually-hidden">Next</span>
						</button>
						@endif
					</div>
				@endif
			</div>
		</div>
	</div>
	@endforeach
</div>

{{-- Carousels ko ek baar khud init: ride carousel, 4s, hover par pause, wrap on. Har slide par (auto ya arrow) autoplay dobara zinda; hover ho to Bootstrap mouseleave par khud resume karta hai --}}
@push('scripts')
<script>
(function () {
	if (!window.bootstrap) { return; }
	document.querySelectorAll('.dashboard-birthdays-carousel').forEach(function (el) {
		if (el.querySelectorAll('.carousel-item').length < 2) { return; }
		var inst = bootstrap.Carousel.getOrCreateInstance(el, { interval: 4000, ride: 'carousel', pause: 'hover', wrap: true });
		var hovered = false;
		el.addEventListener('mouseenter', function () { hovered = true; });
		el.addEventListener('mouseleave', function () { hovered = false; });
		el.addEventListener('slide.bs.carousel', function () { if (!hovered) { inst.cycle(); } });
		inst.cycle();
	});
})();
</script>
@endpush
