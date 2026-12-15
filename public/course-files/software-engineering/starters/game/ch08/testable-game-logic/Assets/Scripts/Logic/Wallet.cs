using System;

namespace MarketRush.Logic
{
    /// <summary>The stall's takings for the day, in whole FCFA (no cents).
    /// Plain C#: no UnityEngine, so dotnet test can check it.</summary>
    public class Wallet
    {
        public int Balance { get; private set; }

        public Wallet(int startingBalance = 0)
        {
            // TODO 1: a wallet can never start below 0 FCFA.
            //         Throw ArgumentOutOfRangeException for a negative startingBalance; otherwise keep it in Balance.
            throw new NotImplementedException("TODO 1 (Wallet constructor)");
        }

        /// <summary>Adds a sale to the takings.</summary>
        public void Earn(int amount)
        {
            // TODO 2: refuse a negative amount with ArgumentOutOfRangeException, then add it to Balance.
            throw new NotImplementedException("TODO 2 (Wallet.Earn)");
        }

        /// <summary>Pays if there is enough money and returns true.
        /// Returns false, and changes nothing, when the balance is too small.</summary>
        public bool TrySpend(int amount)
        {
            // TODO 3: refuse a negative amount (exception). Not enough money? return false.
            //         Otherwise take the amount off Balance and return true.
            throw new NotImplementedException("TODO 3 (Wallet.TrySpend)");
        }
    }
}
