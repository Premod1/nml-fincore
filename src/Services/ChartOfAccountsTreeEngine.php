<?php

namespace Nml\FinCore\Services;

use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Account;

class ChartOfAccountsTreeEngine
{
    /**
     * Build a full nested Chart of Accounts tree with rollup balances and depth at every node.
     */
    public function getAccountTree(
        ?string $asOfDate = null,
        ?string $startDate = null,
        ?string $sbuCode = null,
        ?string $type = null
    ): array {
        $query = Account::where('is_active', true)->orderBy('code');
        if ($type !== null) {
            $query->where('type', $type);
        }

        $accounts = $query->get();
        $ledger = app(LedgerEngine::class);
        $ownBalances = $ledger->getBalancesForAccounts($accounts->pluck('id')->all(), $sbuCode, $startDate, $asOfDate);

        $byParent = [];
        foreach ($accounts as $acc) {
            $key = $acc->parent_id ?: 0;
            $byParent[$key][] = $acc;
        }

        return $this->buildBranch(0, 0, $byParent, $ownBalances);
    }

    /**
     * Safely re-parent an account to a new parent (or root if null),
     * preventing circular references, self-parenting, and cross-type moves.
     *
     * @throws AccountingException
     */
    public function reparentAccount(int $accountId, ?int $newParentId): Account
    {
        $account = Account::findOrFail($accountId);

        if ($newParentId === null) {
            $account->update(['parent_id' => null]);
            return $account->fresh();
        }

        if ($account->id === $newParentId) {
            throw new AccountingException("Account '{$account->code}' cannot be its own parent.");
        }

        $newParent = Account::findOrFail($newParentId);

        if ($newParent->type !== $account->type) {
            throw new AccountingException(
                "Cannot re-parent account '{$account->code}' ({$account->type->value}) under '{$newParent->code}' ({$newParent->type->value}). Account types must match."
            );
        }

        // Walk up from $newParent to root to ensure $account is NOT an ancestor (circular reference check)
        $cursor = $newParent;
        $visited = [$newParent->id => true];
        while ($cursor->parent_id !== null) {
            if ($cursor->parent_id === $account->id) {
                throw new AccountingException(
                    "Circular reference detected: cannot move account '{$account->code}' under its own descendant '{$newParent->code}'."
                );
            }
            if (isset($visited[$cursor->parent_id])) {
                break;
            }
            $visited[$cursor->parent_id] = true;
            $cursor = Account::find($cursor->parent_id);
            if (!$cursor) {
                break;
            }
        }

        $account->update(['parent_id' => $newParent->id]);

        return $account->fresh();
    }

    protected function buildBranch(int $parentId, int $depth, array $byParent, array $ownBalances): array
    {
        $nodes = [];
        foreach ($byParent[$parentId] ?? [] as $acc) {
            $children = $this->buildBranch($acc->id, $depth + 1, $byParent, $ownBalances);
            $own = round((float) ($ownBalances[$acc->id] ?? 0.0), 2);
            $childrenSum = 0.0;
            foreach ($children as $child) {
                $childrenSum = round($childrenSum + $child['rollup_balance'], 2);
            }

            $nodes[] = [
                'id'             => $acc->id,
                'code'           => $acc->code,
                'name'           => $acc->name,
                'type'           => $acc->type->value,
                'subtype'        => $acc->subtype,
                'parent_id'      => $acc->parent_id,
                'depth'          => $depth,
                'own_balance'    => $own,
                'rollup_balance' => round($own + $childrenSum, 2),
                'children'       => $children,
            ];
        }

        return $nodes;
    }
}
