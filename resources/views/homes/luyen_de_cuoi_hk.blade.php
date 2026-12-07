@extends('layouts.app')

@section('breadcrumb')
<nav aria-label="breadcrumb" style="--bs-breadcrumb-divider: '>';">
    <ol class="breadcrumb mb-1">
        <li class="breadcrumb-item"><a href="/" class="text-decoration-none">Trang chủ</a></li>
        <li class="breadcrumb-item active" aria-current="page">Luyện đề cuối HK</li>
    </ol>
</nav>
@endsection

@section('page_title', 'Luyện đề cuối HK')

@section('content')
@php
    $currentLevel = (int) ($selectedLevel ?? 0);
    $levelOptions = [
        0 => ['label' => 'Random (Ngẫu nhiên)', 'hint' => 'Hệ thống tự chọn mức độ phù hợp khi bắt đầu.', 'text' => '↻', 'bg' => '#e2e8f0', 'fg' => '#475569', 'badge' => 'secondary'],
        1 => ['label' => 'Mức độ 1 - Dễ', 'hint' => 'Chỉ lấy câu hỏi dễ.', 'text' => '1', 'bg' => '#22c55e', 'fg' => '#ffffff', 'badge' => 'primary'],
        2 => ['label' => 'Mức độ 2 - Trung bình', 'hint' => 'Chỉ lấy câu hỏi trung bình.', 'text' => '2', 'bg' => '#f59e0b', 'fg' => '#ffffff', 'badge' => 'warning'],
        3 => ['label' => 'Mức độ 3 - Khó', 'hint' => 'Chỉ lấy câu hỏi khó.', 'text' => '3', 'bg' => '#ef4444', 'fg' => '#ffffff', 'badge' => 'danger'],
    ];
    if (!array_key_exists($currentLevel, $levelOptions)) {
        $currentLevel = 0;
    }
    $currentLevelLabel = $currentLevel === 0
        ? $levelOptions[0]['label']
        : (($levelOptions[$currentLevel]['label'] ?? $levelOptions[1]['label']));
    $currentLevelHint = $currentLevel === 0
        ? $levelOptions[0]['hint']
        : ($levelOptions[$currentLevel]['hint'] ?? '');
    $currentLevelBadge = $currentLevel === 0
        ? $levelOptions[0]['badge']
        : ($levelOptions[$currentLevel]['badge'] ?? 'primary');
    $dropdownOptions = [
        0 => ['label' => $levelOptions[0]['label'], 'text' => '↻', 'bg' => '#e2e8f0', 'fg' => '#475569'],
        1 => ['label' => $levelOptions[1]['label'], 'text' => '1', 'bg' => '#22c55e', 'fg' => '#ffffff'],
        2 => ['label' => $levelOptions[2]['label'], 'text' => '2', 'bg' => '#f59e0b', 'fg' => '#ffffff'],
        3 => ['label' => $levelOptions[3]['label'], 'text' => '3', 'bg' => '#ef4444', 'fg' => '#ffffff'],
    ];
    $currentDropdown = $dropdownOptions[$currentLevel] ?? $dropdownOptions[0];
    $semesterCards = [
        1 => [
            'label' => 'Học kỳ I',
            'icon' => 'school',
            'color' => '#2563eb',
            'count' => (int) ($semesterQuestionCounts[1] ?? 0),
        ],
        2 => [
            'label' => 'Học kỳ II',
            'icon' => 'menu_book',
            'color' => '#dc2626',
            'count' => (int) ($semesterQuestionCounts[2] ?? 0),
        ],
    ];
@endphp

<div class="container py-4 py-lg-5">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="fw-bold mb-1">Luyện đề cuối HK</h1>
            <div class="text-muted">Chọn mức độ trước, sau đó chọn học kỳ để bắt đầu luyện đề.</div>
        </div>
        <a href="/dashboard" class="btn btn-outline-primary px-4">
            <i class="bi bi-house-door me-2"></i>Về trang chủ
        </a>
    </div>

    <div class="bg-white border rounded-4 shadow-sm p-3 p-lg-4 mb-4">
        <div class="row g-3 align-items-center">
            <div class="col-lg-2">
                <div class="fw-bold">Chọn mức độ</div>
            </div>
            <div class="col-lg-4 col-xl-4">
                <div class="dropdown w-100" id="semesterPracticeLevelDropdown">
                    <button
                        class="btn bg-white border w-100 d-flex align-items-center justify-content-between px-3"
                        type="button"
                        id="semesterPracticeLevelToggle"
                        aria-expanded="false"
                        style="height: 42px; border-radius: 12px; border-color: #dbe4f0; box-shadow: 0 8px 24px rgba(15, 23, 42, .05); font-size: 14px; font-weight: 500;"
                    >
                        <span class="d-flex align-items-center gap-2">
                            <span id="semesterPracticeLevelIcon"
                                  class="d-inline-flex align-items-center justify-content-center rounded-circle"
                                  style="width: 22px; height: 22px; background: {{ $currentDropdown['bg'] }}; color: {{ $currentDropdown['fg'] }}; font-size: 10px; font-weight: 700; line-height: 1;">
                                {{ $currentDropdown['text'] }}
                            </span>
                            <span id="semesterPracticeLevelLabel" class="text-dark" style="font-size: 14px;">{{ $currentDropdown['label'] }}</span>
                        </span>
                        <i class="bi bi-chevron-down text-secondary"></i>
                    </button>
                    <ul class="dropdown-menu w-100 shadow-sm border-0 mt-2 p-1" style="border-radius: 14px;">
                        @foreach($dropdownOptions as $value => $option)
                            <li>
                                <a href="#"
                                   class="dropdown-item semester-practice-level-item d-flex align-items-center gap-2 py-2 px-3 rounded-3"
                                   data-level="{{ $value }}"
                                   data-label="{{ $option['label'] }}"
                                   data-text="{{ $option['text'] }}"
                                   data-bg="{{ $option['bg'] }}"
                                   data-fg="{{ $option['fg'] }}"
                                   style="font-size: 14px; {{ $currentLevel === $value ? 'background: rgba(37, 99, 235, .08); color: #2563eb;' : '' }}">
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle"
                                          style="width: 22px; height: 22px; background: {{ $option['bg'] }}; color: {{ $option['fg'] }}; font-size: 10px; font-weight: 700; line-height: 1;">
                                        {{ $option['text'] }}
                                    </span>
                                    <span style="{{ $currentLevel === $value ? 'color: #2563eb; font-weight: 600;' : 'color: #111827;' }}">{{ $option['label'] }}</span>
                                </a>
                            </li>
                    @endforeach
                    </ul>
                </div>
            </div>
            <div class="col-lg-6 col-xl-6">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge rounded-pill text-bg-{{ $currentLevelBadge }}">
                        {{ $currentLevelLabel }}
                    </span>
                    <span class="text-muted">{{ $currentLevelHint }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 g-xl-4">
        @foreach($semesterCards as $semester => $card)
            <div class="col-12 col-md-6">
                <a href="{{ url('/luyen-de-cuoi-hk/' . $semester . '?level=' . $currentLevel) }}" class="d-flex flex-column h-100 text-decoration-none bg-white border rounded-4 shadow-sm p-4">
                    <div class="d-flex align-items-start gap-3 mb-3">
                        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                             style="width: 72px; height: 72px; background: {{ $card['color'] }}18; color: {{ $card['color'] }};">
                            <span class="material-symbols-outlined" style="font-size: 34px; line-height: 1;">{{ $card['icon'] }}</span>
                        </div>
                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5 lh-sm">{{ $card['label'] }}</div>
                            <div class="text-muted small mt-1 lh-sm">Chọn mức độ ở trên rồi bắt đầu luyện đề theo học kỳ này.</div>
                        </div>
                    </div>

                    <div class="mt-auto d-flex align-items-center justify-content-between">
                        <div class="text-dark fw-semibold">{{ number_format($card['count']) }} câu hỏi</div>
                        <span class="btn btn-sm btn-outline-primary px-3">Bắt đầu</span>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
</div>
@endsection

@section('script')
<script>
(function () {
    const dropdown = document.getElementById('semesterPracticeLevelDropdown');
    if (!dropdown) return;

    const toggleBtn = document.getElementById('semesterPracticeLevelToggle');
    const label = document.getElementById('semesterPracticeLevelLabel');
    const iconWrap = document.getElementById('semesterPracticeLevelIcon');
    const menu = dropdown.querySelector('.dropdown-menu');
    const levelItems = dropdown.querySelectorAll('.semester-practice-level-item');

    function closeMenu() {
        if (!menu) return;
        menu.classList.remove('show');
        dropdown.classList.remove('show');
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', 'false');
        }
    }

    function toggleMenu() {
        if (!menu) return;
        const isOpen = menu.classList.contains('show');
        if (isOpen) {
            closeMenu();
        } else {
            menu.classList.add('show');
            dropdown.classList.add('show');
            if (toggleBtn) {
                toggleBtn.setAttribute('aria-expanded', 'true');
            }
        }
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            toggleMenu();
        });
    }

    levelItems.forEach((item) => {
        item.addEventListener('click', function (event) {
            event.preventDefault();

            const level = this.dataset.level || '0';
            const text = this.dataset.text || '↻';
            const bg = this.dataset.bg || '#e2e8f0';
            const fg = this.dataset.fg || '#475569';
            const nextLabel = this.dataset.label || '';

            if (iconWrap) {
                iconWrap.textContent = text;
                iconWrap.style.backgroundColor = bg;
                iconWrap.style.color = fg;
            }

            if (label) {
                label.textContent = nextLabel;
            }

            const url = new URL(window.location.href);
            url.searchParams.set('level', level);
            window.location.href = url.toString();
        });
    });

    document.addEventListener('click', function (event) {
        if (!dropdown.contains(event.target)) {
            closeMenu();
        }
    });
})();
</script>
@endsection
