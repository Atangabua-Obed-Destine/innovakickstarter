using MarketRush.Logic;
using NUnit.Framework;

public class LiveShopTests
{
    [Test]
    public void A_good_price_from_the_API_replaces_the_shelf_price()
    {
        var shop = new LiveShop();
        Assert.IsTrue(shop.AcceptPrice(1, 650));
        Assert.AreEqual(650, shop.PriceOf(1, 600));
    }

    [Test]
    public void Without_an_API_price_the_shelf_price_is_used()
    {
        Assert.AreEqual(600, new LiveShop().PriceOf(1, 600));
    }

    [TestCase(0, 600)]
    [TestCase(-3, 600)]
    [TestCase(1, 0)]
    [TestCase(1, -50)]
    [TestCase(1, LiveShop.MaxPriceFcfa + 1)]
    public void Prices_that_cannot_be_right_are_refused(int id, int price)
    {
        var shop = new LiveShop();
        Assert.IsFalse(shop.AcceptPrice(id, price));
        Assert.AreEqual(0, shop.KnownPrices);
    }

    [Test, Ignore("TODO 4: write this test, then delete this Ignore")]
    public void A_refused_price_keeps_the_last_good_one()
    {
        // Accept 760 FCFA for Sugar (id 9), then try -1 for the same product.
        // Assert that PriceOf(9, 700) still gives 760.
    }

    [Test]
    public void A_branch_with_little_stock_starts_the_crate_with_what_it_has()
    {
        var shop = new LiveShop();
        shop.AcceptStock(7, 3);
        Assert.AreEqual(3, shop.StartingStock(7, 5));
    }

    [Test]
    public void A_branch_with_plenty_fills_the_crate_but_never_more()
    {
        var shop = new LiveShop();
        shop.AcceptStock(20, 89);
        Assert.AreEqual(5, shop.StartingStock(20, 5));
    }

    [Test]
    public void Out_of_stock_at_the_branch_means_an_empty_crate()
    {
        var shop = new LiveShop();
        shop.AcceptStock(1, 0);
        Assert.AreEqual(0, shop.StartingStock(1, 5));
    }

    [Test]
    public void Unknown_stock_means_a_full_crate_so_the_game_plays_offline()
    {
        Assert.AreEqual(5, new LiveShop().StartingStock(13, 5));
    }

    [Test, Ignore("TODO 5: write this test, then delete this Ignore")]
    public void Negative_stock_is_ignored()
    {
        // AcceptStock(13, -2) must return false, and Soap's crate must still start full (5).
    }
}
