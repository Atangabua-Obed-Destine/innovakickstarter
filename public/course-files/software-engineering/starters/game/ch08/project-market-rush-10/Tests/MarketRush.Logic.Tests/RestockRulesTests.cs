using System;
using MarketRush.Logic;
using NUnit.Framework;

namespace MarketRush.Logic.Tests
{
    public class RestockRulesTests
    {
        // Self-checks. They pass once TODO 1 is done. Do not change them.
        [Test]
        public void AnEvenPriceCostsExactlyHalfPerItem()
        {
            Assert.AreEqual(5 * 380, RestockRules.CostFor(760, 5));   // Sugar 1kg
        }

        [TestCase(1395)]   // Palm Oil 1L
        [TestCase(410)]    // Soap (bar)
        [TestCase(510)]    // Maggi Cubes (pack)
        public void FiveCostFiveTimesOne(int price)
        {
            Assert.AreEqual(5 * RestockRules.CostFor(price, 1), RestockRules.CostFor(price, RestockRules.BatchSize));
        }

        [Test]
        public void OneItemNeverCostsMoreThanHalfThePrice()
        {
            Assert.LessOrEqual(2 * RestockRules.CostFor(1395, 1), 1395);
        }

        // Your tests (at least 3). Delete the Ignore part and write the body.
        [Test, Ignore("TODO 2: the exact cost of 5 Palm Oil 1L, worked out by hand")]
        public void PalmOilCostsTheExactAmount()
        {
        }

        [Test, Ignore("TODO 3: a negative price or count is refused")]
        public void NegativeValuesAreRefused()
        {
        }

        [Test, Ignore("TODO 4: restocking nothing costs nothing")]
        public void ZeroItemsCostNothing()
        {
        }
    }
}
