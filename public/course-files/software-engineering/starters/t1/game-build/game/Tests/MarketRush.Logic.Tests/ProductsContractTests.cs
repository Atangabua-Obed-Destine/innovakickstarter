using System.IO;
using System.Text.Json;
using MarketRush.Logic;
using NUnit.Framework;

// Consumer contract test for the game: the examples in contract/examples are the squad's agreement.
// If someone renames price_fcfa or quantity there, this test goes red in CI before the game breaks in the shop.
public class ProductsContractTests
{
    private static JsonElement Example(string name)
    {
        // Walk up from the test's bin folder to the repository root, where contract/ lives.
        var dir = new DirectoryInfo(TestContext.CurrentContext.TestDirectory);
        while (dir != null && !File.Exists(Path.Combine(dir.FullName, "contract", "examples", name)))
        {
            dir = dir.Parent;
        }
        Assert.IsNotNull(dir, "contract/examples/" + name + " was not found above " + TestContext.CurrentContext.TestDirectory);
        return JsonDocument.Parse(File.ReadAllText(Path.Combine(dir.FullName, "contract", "examples", name))).RootElement;
    }

    [Test]
    public void Products_come_in_a_data_list_with_an_id_and_a_whole_FCFA_price()
    {
        JsonElement data = Example("products.json").GetProperty("data");
        Assert.Greater(data.GetArrayLength(), 0, "the example list is empty");
        foreach (JsonElement product in data.EnumerateArray())
        {
            Assert.IsTrue(product.GetProperty("id").TryGetInt32(out int id), "id must be a whole number");
            Assert.IsTrue(product.GetProperty("price_fcfa").TryGetInt32(out int price), "price_fcfa must be a whole number of FCFA");
            Assert.IsTrue(new LiveShop().AcceptPrice(id, price), "the game would refuse this price: " + price);
        }
    }

    [Test]
    public void Branch_stock_lists_a_product_id_and_a_quantity_for_each_line()
    {
        JsonElement data = Example("branch-stock.json").GetProperty("data");
        Assert.Greater(data.GetArrayLength(), 0, "the example list is empty");
        foreach (JsonElement line in data.EnumerateArray())
        {
            Assert.IsTrue(line.GetProperty("product_id").TryGetInt32(out int id), "product_id must be a whole number");
            Assert.IsTrue(line.GetProperty("quantity").TryGetInt32(out int quantity), "quantity must be a whole number");
            Assert.IsTrue(new LiveShop().AcceptStock(id, quantity), "the game would refuse this stock line: " + quantity);
        }
    }
}
