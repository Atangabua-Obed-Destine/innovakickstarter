using MarketRush.Logic;
using TMPro;
using UnityEngine;
using UnityEngine.UI;

/// <summary>The heads-up display. It only LISTENS: no other script reaches in to change its text.
/// It subscribes when it is shown (OnEnable) and unsubscribes when it is hidden (OnDisable).</summary>
public class Hud : MonoBehaviour
{
    [SerializeField] private DayController day;
    [SerializeField] private PriceLoader prices;
    [SerializeField] private TMP_Text takingsText;
    [SerializeField] private TMP_Text timeText;
    [SerializeField] private TMP_Text dayText;
    [SerializeField] private TMP_Text pricesText;
    [SerializeField] private TMP_Text saleToast;
    [SerializeField] private Image[] heartIcons;
    [SerializeField] private float toastSeconds = 1f;

    private int shownSeconds = -1;
    private float hideToastAt;

    private void OnEnable()
    {
        // TODO 5: subscribe the five handlers below to the five events:
        //         day.DayStarted, day.SaleMade, day.CustomerLost, day.TakingsChanged and prices.PricesLoaded.

        // TODO 7: the HUD is hidden on the menu, so it may have MISSED events (prices often load there).
        //         Draw the current values now: call OnDayStarted with day.Day and show the price source
        //         (prices.IsLive), or "Prices: loading..." if prices.IsDone is still false.
        saleToast.enabled = false;
    }

    private void OnDisable()
    {
        // TODO 6: unsubscribe all five. Every += needs a matching -=.
    }

    private void Update()
    {
        int seconds = Mathf.CeilToInt(day.SecondsLeft);
        if (seconds != shownSeconds)
        {
            shownSeconds = seconds;
            timeText.text = $"{seconds / 60}:{seconds % 60:00}";
        }

        if (saleToast.enabled && Time.time >= hideToastAt) saleToast.enabled = false;
    }

    private void OnDayStarted(int dayNumber)
    {
        dayText.text = "Day " + dayNumber;
        ShowTakings(day.Takings);
        ShowHearts(day.Hearts);
    }

    private void OnSaleMade(int productId, int amount)
    {
        saleToast.text = "+" + Money.FormatFcfa(amount);
        saleToast.enabled = true;
        hideToastAt = Time.time + toastSeconds;
    }

    private void OnCustomerLost() => ShowHearts(day.Hearts);

    private void ShowTakings(int fcfa) => takingsText.text = "Takings: " + Money.FormatFcfa(fcfa);

    private void ShowHearts(int hearts)
    {
        for (int i = 0; i < heartIcons.Length; i++) heartIcons[i].enabled = i < hearts;
    }

    private void ShowPriceSource(bool live) => pricesText.text = live ? "Prices: live" : "Prices: offline";
}
