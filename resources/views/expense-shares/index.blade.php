@extends('layout.v3.session')
@section('content')
    <p>{{ __('expense_shares.intro') }}</p>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('expense_shares.invite') }}</h3></div>
        <div class="card-body">
            <form method="POST" action="{{ route('expense-shares.invitations.store') }}">
                @csrf
                <div class="row g-2">
                    <div class="col-md-5">
                        <label class="form-label" for="email">{{ __('expense_shares.email') }}</label>
                        <input class="form-control" id="email" name="email" type="email" required value="{{ old('email') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="expires_in_hours">{{ __('expense_shares.expires_in_hours') }}</label>
                        <input class="form-control" id="expires_in_hours" name="expires_in_hours" type="number" min="1" max="720" value="{{ old('expires_in_hours', 168) }}">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button class="btn btn-primary" type="submit">{{ __('expense_shares.invite') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('expense_shares.invitations') }}</h3></div>
        <div class="card-body">
            @if($invitations->isEmpty())
                <p>{{ __('expense_shares.none') }}</p>
            @else
                <table class="table">
                    <thead>
                    <tr>
                        <th>{{ __('expense_shares.email') }}</th>
                        <th>{{ __('expense_shares.status') }}</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($invitations as $invitation)
                        @php
                            $status = $invitation->revoked_at ? 'revoked' : ($invitation->accepted_at ? 'accepted' : ($invitation->expires_at->isPast() ? 'expired' : 'pending'));
                            $incoming = strtolower((string) auth()->user()->email) === strtolower($invitation->invitee_email);
                        @endphp
                        <tr>
                            <td>{{ $invitation->invitee_email }}</td>
                            <td>{{ $status }}</td>
                            <td>
                                @if($incoming && 'pending' === $status)
                                    <form method="POST" action="{{ route('expense-shares.invitations.accept') }}" class="d-flex gap-2">
                                        @csrf
                                        <input type="hidden" name="invitation_id" value="{{ $invitation->id }}">
                                        <input type="hidden" name="token" value="{{ $invitation->token }}">
                                        <select class="form-select" name="account_id" required>
                                            @foreach($accounts as $account)
                                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        <button class="btn btn-success" type="submit">{{ __('expense_shares.accept') }}</button>
                                    </form>
                                @endif
                                @if((int) $invitation->inviter_user_id === $viewerId && null === $invitation->accepted_at && null === $invitation->revoked_at)
                                    <form method="POST" action="{{ route('expense-shares.invitations.revoke', $invitation->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-outline-danger" type="submit">{{ __('expense_shares.revoke') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('expense_shares.grants') }}</h3></div>
        <div class="card-body">
            @if($grants->isEmpty())
                <p>{{ __('expense_shares.none') }}</p>
            @else
                <table class="table">
                    <thead>
                    <tr>
                        <th>{{ __('expense_shares.direction') }}</th>
                        <th>{{ __('expense_shares.counterparty') }}</th>
                        <th>{{ __('expense_shares.account') }}</th>
                        <th>{{ __('expense_shares.currency') }}</th>
                        <th>{{ __('expense_shares.status') }}</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($grants as $grant)
                        <tr>
                            <td>{{ (int) $grant->grantor_user_id === $viewerId ? __('expense_shares.granted') : __('expense_shares.received') }}</td>
                            <td>{{ (int) $grant->grantor_user_id === $viewerId ? $grant->grantee?->email : $grant->grantor?->email }}</td>
                            <td>{{ $grant->account?->name }}</td>
                            <td>{{ $grant->currency?->code }}</td>
                            <td>{{ null === $grant->revoked_at ? 'active' : 'revoked' }}</td>
                            <td>
                                @if((int) $grant->grantor_user_id === $viewerId && null === $grant->revoked_at)
                                    <form method="POST" action="{{ route('expense-shares.grants.revoke', $grant->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-outline-danger" type="submit">{{ __('expense_shares.revoke') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('expense_shares.create') }}</h3></div>
        <div class="card-body">
            <form method="POST" action="{{ route('expense-shares.store') }}">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotency) }}">
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label" for="grant_id">{{ __('expense_shares.granted_account') }}</label>
                        <select class="form-select" id="grant_id" name="grant_id" required>
                            @foreach($shareable as $option)
                                <option value="{{ $option->id }}">{{ $option->account?->name }} ({{ $option->currency?->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="source_account_id">{{ __('expense_shares.source') }}</label>
                        <select class="form-select" id="source_account_id" name="source_account_id" required>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="amount">{{ __('expense_shares.amount') }}</label>
                        <input class="form-control" id="amount" name="amount" required value="{{ old('amount') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="description">{{ __('expense_shares.description') }}</label>
                        <input class="form-control" id="description" name="description" required value="{{ old('description') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="date">{{ __('expense_shares.date') }}</label>
                        <input class="form-control" id="date" name="date" type="datetime-local" required value="{{ old('date') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="destination_name">{{ __('expense_shares.destination') }}</label>
                        <input class="form-control" id="destination_name" name="destination_name" required value="{{ old('destination_name') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="category_name">{{ __('expense_shares.category') }}</label>
                        <input class="form-control" id="category_name" name="category_name" value="{{ old('category_name') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="budget_name">{{ __('expense_shares.budget') }}</label>
                        <input class="form-control" id="budget_name" name="budget_name" value="{{ old('budget_name') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">{{ __('expense_shares.notes') }}</label>
                        <textarea class="form-control" id="notes" name="notes">{{ old('notes') }}</textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary" type="submit">{{ __('expense_shares.create') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
