using MarketRush.Logic;
using TMPro;
using UnityEngine;
using UnityEngine.UI;

/// <summary>The end-of-day screen: the result, the target and 0 to 3 stars.
/// The star rule lives in DayRules.Stars (plain C#), not here.</summary>
public class DayOverPanel : MonoBehaviour
{
    [SerializeField] private TMP_Text titleText;
    [SerializeField] private TMP_Text resultText;
    [SerializeField] private Image[] stars;
    [SerializeField] private Color starOn = new Color(1f, 0.78f, 0.1f, 1f);
    [SerializeField] private Color starOff = new Color(1f, 1f, 1f, 0.25f);
    [SerializeField] private GameObject nextDayButton;
    [SerializeField] private GameObject retryButton;

    public void Show(int day, int earned, int customersLost)
    {
        // TODO 1: get today's target and the number of stars from DayRules (do not write the rule again here).

        // TODO 2: titleText: a happy title when there is at least one star, an honest one when there is none.
        //         resultText: takings, target and customers lost, with Money.FormatFcfa for every amount.

        // TODO 3: colour the star images: the first <star count> get starOn, the rest get starOff.

        // TODO 4: show "Next day" only when the target was met, and "Try again" only when it was not.

        gameObject.SetActive(true);
    }

    // Right-click the component title in the Inspector (in Play mode) to try these.
    [ContextMenu("Preview: day 1, 7,500 FCFA, 1 lost")]
    private void PreviewGoodDay() => Show(1, 7500, 1);

    [ContextMenu("Preview: day 1, 4,999 FCFA, 0 lost")]
    private void PreviewMissedDay() => Show(1, 4999, 0);
}
