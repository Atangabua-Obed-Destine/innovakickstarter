using MarketRush.Logic;
using NUnit.Framework;

// The same kind of test, run INSIDE Unity by the Test Runner window (Edit Mode).
// Put this file in the test assembly folder the Test Runner creates for you (step 9),
// and add MarketRush.Logic to that folder's Assembly Definition References.
// Unity's NUnit is based on version 3.5: stick to Assert.AreEqual / Assert.IsTrue / Assert.That.
public class WalletEditModeTests
{
    [Test]
    public void TwoSalesAddUp()
    {
        var wallet = new Wallet();
        wallet.Earn(600);   // Bread (loaf)
        wallet.Earn(410);   // Soap (bar)
        Assert.AreEqual(1010, wallet.Balance);
    }
}
