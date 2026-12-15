using System;
using MarketRush.Logic;
using NUnit.Framework;

namespace MarketRush.Logic.Tests
{
    public class InventoryTests
    {
        // Self-checks: they pass once TODO 4-6 in Inventory.cs are done. Do not change them.
        [Test]
        public void TakingFromAnEmptyShelfFailsAndChangesNothing()
        {
            var inv = new Inventory();
            Assert.IsFalse(inv.TryTake(9));   // 9 = Sugar 1kg
            Assert.AreEqual(0, inv.Quantity(9));
        }

        [Test]
        public void RestockThenTake()
        {
            var inv = new Inventory();
            inv.Restock(9, 2);
            Assert.IsTrue(inv.TryTake(9));
            Assert.IsTrue(inv.TryTake(9));
            Assert.IsFalse(inv.TryTake(9));
            Assert.AreEqual(0, inv.Quantity(9));
        }

        // Your tests. Delete the Ignore part and write the body.
        [Test, Ignore("TODO 10: write this test")]
        public void RestockingZeroIsRefused()
        {
        }

        // Market Rush crates start with 5 items and use reorder level 2.
        // Take items one by one and check the status at each step that matters.
        [Test, Ignore("TODO 11: write this test")]
        public void ACrateGoesFromOkToLowToRestock()
        {
        }
    }
}
