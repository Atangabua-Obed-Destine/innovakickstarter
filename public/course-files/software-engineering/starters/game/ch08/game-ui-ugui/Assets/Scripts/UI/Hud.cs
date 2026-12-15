using MarketRush.Logic;
using TMPro;
using UnityEngine;
using UnityEngine.UI;

/// <summary>The heads-up display: takings, time left, hearts and the day number.
/// Each Show method changes the text only when the value really changed.</summary>
public class Hud : MonoBehaviour
{
    [SerializeField] private TMP_Text takingsText;
    [SerializeField] private TMP_Text timeText;
    [SerializeField] private TMP_Text dayText;
    [SerializeField] private Image[] heartIcons;

    // -1 means "nothing shown yet", so the first real value always gets drawn.
    private int shownTakings = -1;
    private int shownSeconds = -1;
    private int shownHearts = -1;
    private int shownDay = -1;

    public void ShowTakings(int fcfa)
    {
        if (fcfa == shownTakings) return;
        shownTakings = fcfa;
        takingsText.text = "Takings: " + Money.FormatFcfa(fcfa);
    }

    public void ShowTime(float secondsLeft)
    {
        // TODO 1: round UP to whole seconds (Mathf.CeilToInt), so 0.4 s left still shows 0:01.
        //         Stop here if that whole number is already on screen.
        //         Otherwise remember it and show minutes:seconds, for example 1:05 (seconds always 2 digits).
    }

    public void ShowHearts(int hearts)
    {
        // TODO 2: same pattern. Then turn each heart image on (enabled = true) only if its index is below 'hearts'.
    }

    public void ShowDay(int day)
    {
        if (day == shownDay) return;
        shownDay = day;
        dayText.text = "Day " + day;
    }

    // Right-click the component title in the Inspector (in Play mode) to try your HUD without playing.
    [ContextMenu("Preview: day 2, 7,500 FCFA, 1:05, 2 hearts")]
    private void Preview()
    {
        ShowDay(2);
        ShowTakings(7500);
        ShowTime(65f);
        ShowHearts(2);
    }
}
