using System;
using MarketRush.Logic;
using NUnit.Framework;

namespace MarketRush.Logic.Tests
{
    public class WalletTests
    {
        // Self-checks: they pass once TODO 1-3 in Wallet.cs are done. Do not change them.
        [Test]
        public void EarnThenSpend()
        {
            var w = new Wallet();
            w.Earn(760);                      // one Sugar 1kg sold
            Assert.IsTrue(w.TrySpend(600));
            Assert.AreEqual(160, w.Balance);
        }

        [Test]
        public void CannotSpendMoreThanTheBalance()
        {
            var w = new Wallet(500);
            Assert.IsFalse(w.TrySpend(501));
            Assert.AreEqual(500, w.Balance);
        }

        // Your tests. Delete the Ignore part and write the body: Arrange, Act, Assert.
        // Hint: Assert.Throws<ArgumentOutOfRangeException>(() => ...code that should throw...);
        [Test, Ignore("TODO 8: write this test")]
        public void NegativeEarningsAreRefused()
        {
        }

        [Test, Ignore("TODO 9: write this test")]
        public void ANewWalletCannotStartBelowZero()
        {
        }
    }
}
