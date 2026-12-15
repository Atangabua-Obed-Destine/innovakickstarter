using MarketRush.Logic;
using TMPro;
using UnityEngine;

// Shows the day's takings in the test stall.
public class StallHud : MonoBehaviour
{
    [SerializeField] private TMP_Text takingsText;

    private int takings;

    public void AddSale(int priceFcfa)
    {
        takings += priceFcfa;
        takingsText.text = $"Takings: {Money.FormatFcfa(takings)}";
    }
}
