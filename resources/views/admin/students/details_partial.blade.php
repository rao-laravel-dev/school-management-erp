<div class="container-fluid p-2">
    {{-- ROW 1: Header (Photo + Basic Info) --}}
    <div class="row g-2 mb-2">
        <div class="col-md-3">
            <div class="border rounded p-1 bg-light text-center">
                <img src="{{ $student->photo_url }}"
                    class="img-fluid rounded" style="width: 100%; height: 160px; object-fit: cover;" alt="Profile">
            </div>
        </div>
        <div class="col-md-9">
            <h5 class="fw-bold text-primary mb-2">{{ ucfirst($student->first_name) }} {{ ucfirst($student->last_name) }}</h5>
            <div class="row row-cols-2 g-2">
                <div class="col"><small class="text-muted">Reg No:</small>
                    <div class="fw-bold">{{ $student->admission_no }}</div>
                </div>
                <div class="col"><small class="text-muted">Username:</small>
                    <div class="fw-bold">{{ $student->user->username ?? 'N/A' }}</div>
                </div>
                <div class="col"><small class="text-muted">Class/Section:</small>
                    <div class="fw-bold">{{ $enrollment->schoolClass->name ?? 'N/A' }} ({{ $enrollment->section->name ?? 'N/A' }})</div>
                </div>
                <div class="col"><small class="text-muted">Phone:</small>
                    <div class="fw-bold">{{ $student->parent->father_phone }}</div>
                </div>
                <div class="col"><small class="text-muted">DOB:</small>
                    <div class="fw-bold">{{ \Carbon\Carbon::parse($student->date_of_birth)->format('d M, Y') }}</div>
                </div>
                <div class="col"><small class="text-muted">Admission Date:</small>
                    <div class="fw-bold">{{ \Carbon\Carbon::parse($student->admission_date)->format('d M, Y') }}</div>
                </div>
            </div>
        </div>
    </div>
    <hr>

    {{-- ROW 2: Fee & Parent --}}
    <div class="row g-2 mb-2">
        <div class="col-md-6">
            <div class="alert alert-info p-2 m-0 border-0 shadow-sm">
                <small class="text-uppercase fw-bold text-primary">Fee Information</small>
                <hr class="my-1">
                <div class="row mt-1 small">
                    {{-- old: <div class="col-6">Monthly Fee: <strong class="text-primary">{{ number_format($student->fee_structure ?? 0, 0) }}</strong></div> --}}
                    <div class="col-6">Monthly Fee:
                        @forelse($monthlyFee['items'] as $item)
                        <strong class="text-primary d-block">
                            @if($item['discount'] > 0)
                            Rs {{ number_format($item['amount'], 0) }} - {{ number_format($item['discount'], 0) }} = Rs {{ number_format($item['net'], 0) }}
                            @else
                            Rs {{ number_format($item['amount'], 0) }}
                            @endif
                            @if(count($monthlyFee['items']) > 1)<small class="text-muted">({{ $item['name'] }})</small>@endif
                        </strong>
                        @empty
                        <strong class="text-muted">No monthly fee structure</strong>
                        @endforelse
                        @if(count($monthlyFee['items']) > 1)
                        <strong class="text-primary d-block">Total: Rs {{ number_format($monthlyFee['net'], 0) }}</strong>
                        @endif
                    </div>
                    {{-- old: <div class="col-6">Status: <strong class="text-success">{{ ucfirst($student->status ?? 'Active') }}</strong></div> --}}
                    <div class="col-6">Status:
                        @if((int) $student->status === \App\Models\Student::STATUS_LEFT)
                        <span class="badge badge-school-left">School Left</span>
                        @else
                        <strong class="{{ (int) $student->status === 1 ? 'text-success' : 'text-danger' }}">{{ \App\Models\Student::STATUS_LABELS[(int) $student->status] ?? 'Active' }}</strong>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="alert alert-warning p-2 m-0 border-0 shadow-sm">
                <small class="text-uppercase fw-bold text-warning">Parent Details</small>
                <hr class="my-1">
                <div class="row mt-1 small">
                    <div class="col-6">Father: <strong class="text-dark dark-readable">{{ $student->parent->father_name ?? 'N/A' }}</strong></div>
                    <div class="col-6">CNIC: <strong class="text-dark dark-readable">{{ $student->parent->father_cnic ?? 'N/A' }}</strong></div>
                    <div class="col-12">Contact: <strong class="text-dark dark-readable">{{ $student->parent->father_phone ?? 'N/A' }}</strong></div>
                </div>
            </div>
        </div>
    </div>

    {{-- ROW 3: Emergency & Medical --}}
    <div class="row g-2 mb-2">
        <div class="col-md-6">
            <div class="alert alert-danger p-2 m-0 border-0 shadow-sm">
                <small class="fw-bold text-uppercase d-block mb-1">Emergency Contact</small>
                <hr class="my-1">
                <div class="small d-flex justify-content-between">
                    <span>Name:</span>
                    {{-- Student ke model mein agar emergency_name field hai to ye use karein --}}
                    <strong>{{ $student->guardian_name ?? ($student->parent->guardian_name ?? 'N/A') }}</strong>
                </div>
                <div class="small d-flex justify-content-between">
                    <span>Relation:</span>
                    {{-- Yahan $student->parent use karein --}}
                    <strong>{{ $student->parent->guardian_relation ? ucfirst($student->parent->guardian_relation) : 'N/A' }}</strong>
                </div>
                <div class="small d-flex justify-content-between">
                    <span>Address:</span>
                    {{-- Yahan $student->parent use karein --}}
                    <strong>{{ $student->parent->guardian_address ? ucfirst($student->parent->guardian_address) : 'N/A' }}</strong>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="alert alert-primary p-2 m-0 border-0 shadow-sm">
                <small class="fw-bold text-uppercase d-block mb-1">Medical/Other</small>
                <hr class="my-1">
                <div class="small">Blood Group: <strong>{{ $student->blood_group ?? 'N/A' }}</strong></div>
                <div class="small">Health Issues: <strong>{{ $student->medical_history ?? 'None' }}</strong></div>
            </div>
        </div>
    </div>

    {{-- ROW 4: Address --}}
    <div class="row g-2">
        <div class="col-12">
            <div class="alert alert-success p-2 m-0 border-0 shadow-sm">
                <small class="fw-bold text-uppercase">Residential Address:</small>
                <hr class="my-1">
                <span class="small d-block fw-bold">{{ $student->parent->guardian_address }}</span>
            </div>
        </div>
    </div>

    {{-- ROW 5: Attendance Summary --}}
    <div class="row g-2 mt-1">
        <div class="col-12">
            <div class="alert alert-dark p-2 m-0 border-0 shadow-sm">
                <small class="fw-bold text-uppercase">Attendance Summary</small>
                <hr class="my-1">
                <div class="row text-center">
                    <div class="col-4">
                        <div class="small">Present</div>
                        <strong class="text-success">{{ $enrollment->attendance->where('status', \App\Models\Attendance::STATUS_PRESENT)->count() }}</strong>
                    </div>
                    <div class="col-4">
                        <div class="small">Absent</div>
                        <strong class="text-danger">{{ $enrollment->attendance->where('status', \App\Models\Attendance::STATUS_ABSENT)->count() }}</strong>
                    </div>
                    <div class="col-4">
                        <div class="small">Other</div>
                        <strong class="text-warning">{{ $enrollment->attendance->whereIn('status', [\App\Models\Attendance::STATUS_LATE, \App\Models\Attendance::STATUS_HALF_DAY])->count() }}</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ROW 6: Current Month Fee --}}
    @can('access-fee-collections')
    <div class="row g-2 mt-1">
        <div class="col-12">
            <div class="alert alert-info p-2 m-0 border-0 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <small class="fw-bold text-uppercase">Current Month Fee ({{ $currentMonthLabel }})</small>
                    <small>
                        @if($currentVoucher)
                        Voucher #{{ $currentVoucher->voucher_no }}
                        <span class="badge {{ ['paid' => 'bg-success', 'cancelled' => 'bg-secondary'][$currentVoucher->status] ?? 'bg-danger' }}">{{ ucfirst($currentVoucher->status) }}</span>
                        @else
                        No voucher
                        @endif
                    </small>
                </div>
                <hr class="my-1">
                @if($currentFees && $currentFees->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0 small text-nowrap">
                        <thead>
                            <tr>
                                <th>Fee Type</th>
                                <th class="text-end">Amount</th>
                                <th class="text-end">Discount</th>
                                <th class="text-end">Concession</th>
                                <th class="text-end">Paid</th>
                                <th class="text-end">Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($currentFees as $f)
                            <tr>
                                <td>{{ $f->feeType->name ?? '-' }}@if($f->feeAssignment) - {{ $f->feeAssignment->title }}@endif</td>
                                <td class="text-end">{{ number_format($f->amount, 2) }}</td>
                                <td class="text-end">{{ number_format($f->discount, 2) }}</td>
                                <td class="text-end">{{ number_format($f->concession_total, 2) }}</td>
                                <td class="text-end">{{ number_format($f->cash_paid, 2) }}</td>
                                <td class="text-end">{{ number_format($f->amount - $f->discount - $f->paid_amount, 2) }}</td>
                                <td>
                                    <span class="badge {{ ['paid' => 'bg-success', 'partial' => 'bg-warning text-dark', 'unpaid' => 'bg-danger'][$f->status] ?? 'bg-secondary' }}">{{ ucfirst($f->status) }}</span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <div class="small">No fee generated for {{ $currentMonthLabel }}</div>
                @endif
            </div>
        </div>
    </div>
    @endcan

    {{-- ROW 7: Student Ledger --}}
    @can('access-student-ledger')
    @if($ledger)
    <div class="row g-2 mt-1">
        <div class="col-12">
            <div class="alert alert-secondary p-2 m-0 border-0 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <small class="fw-bold text-uppercase">Student Ledger{{ $ledger['year'] ? ' (' . $ledger['year']->name . ')' : '' }}</small>
                    <a href="{{ route('student_ledger.index', ['student_id' => $student->id]) }}" class="small" target="_blank">Open full ledger</a>
                </div>
                <hr class="my-1">
                <div class="table-responsive" style="max-height: 260px; overflow-y: auto;">
                    <table class="table table-sm table-bordered mb-0 small">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Description</th>
                                <th class="text-end">Debit</th>
                                <th class="text-end">Paid</th>
                                <th class="text-end">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($ledger['opening'] !== null)
                            <tr>
                                <td></td>
                                <td>Opening Balance</td>
                                <td></td>
                                <td></td>
                                <td class="text-end">{{ number_format($ledger['opening'], 2) }}</td>
                            </tr>
                            @endif
                            @forelse($ledger['rows'] as $r)
                            <tr class="{{ $r->excluded ? 'text-muted' : '' }}">
                                <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->date)->format('d-m-Y') }}</td>
                                <td>{{ $r->description }}@if($r->excluded) (Excluded)@elseif($r->type === 'pending_late') (Pending)@endif</td>
                                <td class="text-end">{{ $r->debit != 0 ? number_format($r->debit, 2) : '' }}</td>
                                <td class="text-end">{{ $r->paid > 0 ? number_format($r->paid, 2) : '' }}</td>
                                <td class="text-end">{{ $r->balance !== null ? number_format($r->balance, 2) : '' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="text-center">No ledger entries.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="fw-bold">
                                <td colspan="2">Amount {{ number_format($ledger['totals']['amount'], 2) }} | Discount {{ number_format($ledger['totals']['discount'], 2) }}</td>
                                <td></td>
                                <td class="text-end">{{ number_format($ledger['totals']['paid'], 2) }}</td>
                                <td class="text-end">{{ number_format($ledger['totals']['closing'], 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endif
    @endcan
</div>